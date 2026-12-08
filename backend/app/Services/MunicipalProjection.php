<?php

namespace App\Services;

use App\Models\Campaign;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * CR-09: proyección de demanda y de compra de juguetes a partir de campañas históricas.
 *
 * Método:
 *  1. Por cada campaña histórica se cuentan los beneficiarios (sin anuladas ni duplicados confirmados)
 *     y las entregas efectivas, por territorio, tramo de edad y sexo.
 *  2. La demanda total proyectada es la de la última campaña ajustada por el crecimiento medio entre campañas
 *     (o por el crecimiento que indique el usuario).
 *  3. La demanda se reparte según la participación histórica de cada grupo, y las entregas esperadas
 *     usan la tasa real de entrega de ese grupo.
 *  4. La compra recomendada agrega un margen de seguridad sobre las entregas esperadas.
 */
class MunicipalProjection
{
    public const AGE_GROUPS = ['0-3', '4-7', '8-10', 'unknown'];

    public const SEXES = ['F', 'M', 'unknown'];

    public function project(Campaign $target, Collection $history, float $marginPct, ?float $growthPct = null): array
    {
        $rows = $history->isEmpty() ? collect() : $this->historicalRows($history->pluck('id')->all());
        $byCampaign = $history->sortBy('year')->values()->map(function (Campaign $campaign) use ($rows): array {
            $own = $rows->where('campaign_id', $campaign->id);
            $registered = (int) $own->sum('registered');
            $delivered = (int) $own->sum('delivered');

            return [
                'id' => $campaign->id, 'name' => $campaign->name, 'year' => $campaign->year,
                'registered' => $registered, 'delivered' => $delivered, 'delivery_rate' => $this->rate($delivered, $registered),
            ];
        });

        $observedGrowth = $this->averageGrowth($byCampaign->pluck('registered')->all());
        $growth = $growthPct ?? $observedGrowth;
        $baseline = (int) ($byCampaign->last()['registered'] ?? 0);
        $projectedTotal = $baseline * (1 + $growth / 100);
        $historicalTotal = (int) $rows->sum('registered');

        // Cada celda territorio × edad × sexo con su participación y tasa histórica.
        $cells = $rows->groupBy(fn (array $row): string => $row['sector_id'].'|'.$row['age_group'].'|'.$row['sex'])
            ->map(function (Collection $group) use ($historicalTotal, $projectedTotal, $byCampaign): array {
                $first = $group->first();
                $registered = (int) $group->sum('registered');
                $delivered = (int) $group->sum('delivered');
                $demand = $historicalTotal > 0 ? $projectedTotal * $registered / $historicalTotal : 0.0;

                return [
                    'sector_id' => $first['sector_id'], 'territory' => $first['territory'], 'age_group' => $first['age_group'], 'sex' => $first['sex'],
                    'historical_registered' => $registered, 'historical_delivered' => $delivered,
                    'average_registered' => round($registered / max($byCampaign->count(), 1), 1),
                    'delivery_rate' => $this->rate($delivered, $registered),
                    'demand' => $demand, 'deliveries' => $registered > 0 ? $demand * $delivered / $registered : 0.0,
                ];
            })->values();

        $summarize = fn (Collection $group, array $keys): array => $keys + $this->summary($group, $marginPct, $historicalTotal);
        $current = DB::table('campaign_registrations')->where('campaign_id', $target->id)->where('status', '<>', 'anulado')->count();

        return [
            'campaign' => $target->only(['id', 'name', 'year', 'status']),
            'generated_at' => now('America/Santiago')->toIso8601String(),
            'assumptions' => [
                'history_campaigns' => $byCampaign->count(),
                'baseline_registered' => $baseline,
                'observed_growth_pct' => round($observedGrowth, 1),
                'growth_pct' => round($growth, 1),
                'growth_source' => $growthPct === null ? 'historical' : 'manual',
                'margin_pct' => round($marginPct, 1),
            ],
            'history' => $byCampaign->all(),
            'current_registered' => $current,
            'totals' => $this->summary($cells, $marginPct, $historicalTotal),
            'territory' => $cells->groupBy('sector_id')->map(fn (Collection $group) => $summarize($group, [
                'sector_id' => $group->first()['sector_id'], 'territory' => $group->first()['territory'],
            ]))->sortByDesc('purchase')->values()->all(),
            'age' => collect(self::AGE_GROUPS)->map(fn (string $age) => $summarize($cells->where('age_group', $age), ['age_group' => $age]))
                ->filter(fn (array $row) => $row['historical_registered'] > 0 || $row['age_group'] !== 'unknown')->values()->all(),
            'sex' => collect(self::SEXES)->map(fn (string $sex) => $summarize($cells->where('sex', $sex), ['sex' => $sex]))
                ->filter(fn (array $row) => $row['historical_registered'] > 0 || $row['sex'] !== 'unknown')->values()->all(),
            'matrix' => $cells->groupBy(fn (array $cell) => $cell['age_group'].'|'.$cell['sex'])
                ->map(fn (Collection $group) => $summarize($group, ['age_group' => $group->first()['age_group'], 'sex' => $group->first()['sex']]))
                ->values()->all(),
            'detail' => $cells->map(fn (array $cell) => $summarize(collect([$cell]), [
                'sector_id' => $cell['sector_id'], 'territory' => $cell['territory'], 'age_group' => $cell['age_group'], 'sex' => $cell['sex'],
            ]))->sortBy(['territory', 'age_group', 'sex'])->values()->all(),
        ];
    }

    /** Campañas usadas por defecto: las anteriores al año de la campaña objetivo. */
    public function defaultHistory(Campaign $target): Collection
    {
        return Campaign::query()->where('year', '<', $target->year)->orderBy('year')->get();
    }

    private function historicalRows(array $campaignIds): Collection
    {
        $age = CampaignReporting::REGISTRATION_AGE;
        $placeholders = implode(',', array_fill(0, count($campaignIds), '?'));
        $sql = <<<SQL
            WITH facts AS (
                SELECT r.campaign_id, coalesce(o.sector_id, child.sector_id) AS sector_id, s.name AS territory,
                       CASE child.sex WHEN 'F' THEN 'F' WHEN 'M' THEN 'M' ELSE 'unknown' END AS sex,
                       $age AS age_years,
                       award.delivery_id IS NOT NULL AS delivered
                FROM campaign_registrations r
                JOIN campaigns c ON c.id = r.campaign_id
                JOIN children child ON child.id = r.child_id
                LEFT JOIN organizations o ON o.id = r.organization_id
                LEFT JOIN sectors s ON s.id = coalesce(o.sector_id, child.sector_id)
                LEFT JOIN campaign_effective_awards award ON award.campaign_id = r.campaign_id
                    AND award.child_id = coalesce(child.municipal_canonical_id, child.id)
                WHERE r.campaign_id IN ($placeholders) AND r.status <> 'anulado'
                  AND NOT coalesce(r.validation_status = 'duplicate', false) AND child.municipal_canonical_id IS NULL
                  AND NOT coalesce(child.duplicate_review_status = 'duplicado_confirmado', false)
            )
            SELECT campaign_id, sector_id, coalesce(territory, 'Sin territorio') AS territory, sex,
                   CASE WHEN age_years BETWEEN 0 AND 3 THEN '0-3' WHEN age_years BETWEEN 4 AND 7 THEN '4-7'
                        WHEN age_years BETWEEN 8 AND 10 THEN '8-10' ELSE 'unknown' END AS age_group,
                   count(*) AS registered, count(*) FILTER (WHERE delivered) AS delivered
            FROM facts GROUP BY campaign_id, sector_id, territory, sex, age_group
            SQL;

        return collect(DB::select($sql, $campaignIds))->map(fn (object $row): array => [
            'campaign_id' => (int) $row->campaign_id, 'sector_id' => $row->sector_id === null ? null : (int) $row->sector_id,
            'territory' => $row->territory, 'sex' => $row->sex, 'age_group' => $row->age_group,
            'registered' => (int) $row->registered, 'delivered' => (int) $row->delivered,
        ]);
    }

    private function summary(Collection $cells, float $marginPct, int $historicalTotal): array
    {
        $registered = (int) $cells->sum('historical_registered');
        $delivered = (int) $cells->sum('historical_delivered');
        $deliveries = (float) $cells->sum('deliveries');

        return [
            'historical_registered' => $registered,
            'historical_delivered' => $delivered,
            'share_pct' => $this->rate($registered, $historicalTotal),
            'delivery_rate' => $this->rate($delivered, $registered),
            'projected_demand' => (int) round($cells->sum('demand')),
            'projected_deliveries' => (int) round($deliveries),
            // Se redondea hacia arriba para no quedar cortos en la compra.
            'purchase' => (int) ceil(round($deliveries * (1 + $marginPct / 100), 6)),
        ];
    }

    /** Crecimiento medio entre campañas consecutivas, en porcentaje. */
    private function averageGrowth(array $totals): float
    {
        $changes = [];
        for ($index = 1; $index < count($totals); $index++) {
            if ($totals[$index - 1] > 0) {
                $changes[] = ($totals[$index] / $totals[$index - 1] - 1) * 100;
            }
        }

        return $changes === [] ? 0.0 : array_sum($changes) / count($changes);
    }

    private function rate(int $numerator, int $denominator): float
    {
        return $denominator > 0 ? round($numerator * 100 / $denominator, 1) : 0.0;
    }
}

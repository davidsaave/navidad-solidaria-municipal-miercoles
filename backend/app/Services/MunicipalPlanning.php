<?php

namespace App\Services;

use App\Models\Campaign;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class MunicipalPlanning
{
    public function snapshot(Campaign $campaign, array $filters): array
    {
        [$cte, $bindings] = $this->cohort($campaign, $filters);
        $sql = <<<SQL
            $cte, breakdown AS (
                SELECT CASE grouping(f.sector_id, f.organization_id, f.age_group, f.sex)
                           WHEN 15 THEN 'total' WHEN 7 THEN 'territory' WHEN 3 THEN 'organization'
                           WHEN 13 THEN 'age' WHEN 14 THEN 'sex' WHEN 0 THEN 'matrix' WHEN 12 THEN 'demographic'
                       END AS kind,
                       f.sector_id, f.territory, f.organization_id, f.organization, f.organization_type, f.age_group, f.sex,
                       count(*) AS registered,
                       count(*) FILTER (WHERE preliminary) AS unique_beneficiaries,
                       count(*) FILTER (WHERE preliminary AND NOT validated) AS needs_review,
                       count(*) FILTER (WHERE validation_status = 'pending') AS pending_validation,
                       count(*) FILTER (WHERE validation_status = 'observed') AS observed,
                       count(*) FILTER (WHERE validation_status IS NULL) AS historical,
                       count(*) FILTER (WHERE possible) AS possible_duplicates,
                       count(*) FILTER (WHERE confirmed_duplicate) AS confirmed_duplicates,
                       count(*) FILTER (WHERE status = 'anulado') AS cancelled,
                       count(*) FILTER (WHERE preliminary) AS preliminary,
                       count(*) FILTER (WHERE validated) AS validated,
                       count(*) FILTER (WHERE validated AND has_effective_award) AS validated_delivered,
                       count(*) FILTER (WHERE validated AND NOT has_effective_award) AS validated_pending,
                       count(*) FILTER (WHERE preliminary AND NOT has_effective_award) AS undelivered,
                       count(*) FILTER (WHERE in_delivery_period) AS effective_deliveries,
                       coalesce(sum(delivered_units) FILTER (WHERE in_delivery_period), 0) AS delivered_units,
                       coalesce(sum(assigned), 0) AS assigned,
                       coalesce(sum(reserved), 0) AS reserved,
                       coalesce(sum(reserved) FILTER (WHERE blocked), 0) AS blocked_reserved,
                       coalesce(sum(reserved) FILTER (WHERE validation_status = 'observed'), 0) AS observed_reserved
                FROM selected f
                GROUP BY GROUPING SETS (
                    (), (f.sector_id, f.territory),
                    (f.sector_id, f.territory, f.organization_id, f.organization, f.organization_type),
                    (f.age_group), (f.sex), (f.age_group, f.sex),
                    (f.sector_id, f.territory, f.organization_id, f.organization, f.organization_type, f.age_group, f.sex)
                )
                HAVING count(*) > 0
            ), supply AS (
                SELECT coalesce(sum(physical),0) AS physical, coalesce(sum(reserved),0) AS reserved,
                       coalesce(sum(available),0) AS available,
                       coalesce(sum(physical) FILTER (WHERE delivery_point_id IS NULL),0) AS central_physical,
                       coalesce(sum(physical) FILTER (WHERE delivery_point_id IS NOT NULL),0) AS points_physical,
                       coalesce(sum(available) FILTER (WHERE usable),0) AS usable_available,
                       coalesce(sum(available) FILTER (WHERE NOT usable),0) AS unavailable_unreserved
                FROM stock_lines
            ), campaign_supply AS (
                SELECT count(*) FILTER (WHERE validated) AS validated,
                       count(*) FILTER (WHERE validated AND has_effective_award) AS validated_delivered,
                       count(*) FILTER (WHERE validated AND NOT has_effective_award) AS validated_pending,
                       coalesce(sum(least(usable_reserved,1)) FILTER (WHERE validated AND NOT has_effective_award),0) AS covered_reservations,
                       coalesce(sum(reserved) FILTER (WHERE validated AND NOT has_effective_award),0) AS reserved_validated_pending,
                       coalesce(sum(reserved) FILTER (WHERE blocked),0) AS blocked_reserved,
                       coalesce(sum(reserved) FILTER (WHERE validation_status = 'observed'),0) AS observed_reserved
                FROM classified
            ), point_demand AS (
                SELECT delivery_point_id, count(*) FILTER (WHERE validated AND NOT has_effective_award) AS pending,
                       coalesce(sum(least(usable_reserved,1)) FILTER (WHERE validated AND NOT has_effective_award),0) AS covered_reservations
                FROM selected GROUP BY delivery_point_id
            ), point_stock AS (
                SELECT delivery_point_id, coalesce(sum(available) FILTER (WHERE usable),0) AS usable_available
                FROM stock_lines WHERE delivery_point_id IS NOT NULL GROUP BY delivery_point_id
            )
            SELECT
                (SELECT row_to_json(meta) FROM (
                    SELECT min(age_reference) AS earliest, max(age_reference) AS latest FROM selected
                ) meta) AS reference,
                (SELECT row_to_json(summary) FROM (
                    SELECT supply.*, campaign_supply.*,
                        coalesce((SELECT sum(a.quantity) FROM toy_assignments a
                            JOIN campaign_registrations r ON r.id = a.campaign_registration_id
                            WHERE a.status = 'reservado' AND r.campaign_id <> (SELECT id FROM campaign_scope)),0) AS other_campaign_reservations,
                        greatest(validated_pending - covered_reservations - usable_available,0) AS deficit,
                        greatest(covered_reservations + usable_available - validated_pending,0) AS surplus
                    FROM supply CROSS JOIN campaign_supply
                ) summary) AS inventory,
                (SELECT json_agg(b ORDER BY b.kind, b.territory, b.organization, b.organization_id, b.age_group, b.sex) FROM breakdown b) AS groups,
                (SELECT json_agg(q ORDER BY q.label) FROM (
                    SELECT p.id, p.name AS label, demand.pending, demand.covered_reservations, coalesce(stock.usable_available,0) AS usable_available,
                           greatest(demand.pending - demand.covered_reservations - coalesce(stock.usable_available,0),0) AS deficit
                    FROM point_demand demand JOIN delivery_points p ON p.id = demand.delivery_point_id
                    LEFT JOIN point_stock stock ON stock.delivery_point_id = p.id
                ) q) AS points,
                (SELECT json_agg(q ORDER BY q.label) FROM (
                    SELECT (registered_at AT TIME ZONE 'America/Santiago')::date AS label, count(*) AS value
                    FROM selected GROUP BY label
                ) q) AS registrations_by_date,
                (SELECT json_agg(q ORDER BY q.label) FROM (
                    SELECT (delivered_at AT TIME ZONE 'America/Santiago')::date AS label, count(*) AS value
                    FROM selected WHERE in_delivery_period GROUP BY label
                ) q) AS deliveries_by_date
            SQL;

        $result = DB::selectOne($sql, $bindings);
        $data = array_map(fn (?string $value) => $value === null ? [] : json_decode($value, true, flags: JSON_THROW_ON_ERROR), (array) $result);
        $groups = collect($data['groups'])->groupBy('kind');
        $totals = $groups->get('total')?->first() ?? array_fill_keys([
            'registered', 'unique_beneficiaries', 'needs_review', 'pending_validation', 'observed', 'historical', 'possible_duplicates',
            'confirmed_duplicates', 'cancelled', 'preliminary', 'validated', 'validated_delivered', 'validated_pending',
            'undelivered', 'effective_deliveries', 'delivered_units', 'assigned', 'reserved', 'blocked_reserved', 'observed_reserved',
        ], 0);

        unset($data['groups']);

        return $data + [
            'campaign' => $campaign->only(['id', 'name', 'year', 'starts_on', 'ends_on']),
            'filters' => $filters,
            'generated_at' => now('America/Santiago')->toIso8601String(),
            'totals' => $totals,
            'validation_progress' => $this->percentage($totals['validated'], $totals['preliminary']),
            'delivery_progress' => $this->percentage($totals['validated_delivered'], $totals['validated']),
            'groups' => $groups->except('total'),
        ];
    }

    public function selectedIds(Campaign $campaign, array $filters, bool $pendingOnly = false): Builder
    {
        [$cte, $bindings] = $this->cohort($campaign, $filters);

        $pending = $pendingOnly ? ' WHERE validated AND NOT has_effective_award' : '';

        return DB::query()->fromRaw("($cte SELECT id FROM selected$pending) AS planning_scope", $bindings)->select('id');
    }

    private function cohort(Campaign $campaign, array $filters): array
    {
        [$conditions, $bindings] = $this->cohortConditions($filters);
        [$deliveryConditions, $deliveryBindings] = $this->period($filters, 'delivery', 'f.delivered_at');
        $cohort = $conditions === [] ? 'true' : implode(' and ', $conditions);
        $deliveryPeriod = $deliveryConditions === [] ? 'true' : implode(' and ', $deliveryConditions);
        $age = CampaignReporting::REGISTRATION_AGE;
        $cte = <<<SQL
            WITH campaign_scope AS (SELECT CAST(? AS bigint) AS id),
            match_children AS (
                SELECT r.child_id FROM municipal_registration_matches m
                JOIN campaign_registrations r ON r.id = m.campaign_registration_id WHERE m.resolution IS NULL
                UNION
                SELECT m.candidate_child_id FROM municipal_registration_matches m WHERE m.resolution IS NULL
            ), stock_lines AS MATERIALIZED (
                SELECT b.id, b.delivery_point_id, b.on_hand_quantity AS physical, b.reserved_quantity AS reserved,
                       b.on_hand_quantity - b.reserved_quantity AS available,
                       t.is_active AND (b.delivery_point_id IS NULL OR (p.is_active AND s.is_active)) AS usable
                FROM inventory_balances b JOIN toys t ON t.id = b.toy_id
                LEFT JOIN delivery_points p ON p.id = b.delivery_point_id LEFT JOIN sectors s ON s.id = p.sector_id
            ), assignment_totals AS (
                SELECT a.campaign_registration_id,
                       sum(a.quantity) FILTER (WHERE a.status IN ('reservado','entregado')) AS assigned,
                       sum(a.quantity) FILTER (WHERE a.status = 'reservado') AS reserved,
                       sum(a.quantity) FILTER (WHERE a.status = 'reservado' AND b.usable) AS usable_reserved
                FROM toy_assignments a JOIN campaign_registrations r ON r.id = a.campaign_registration_id
                JOIN campaign_scope cs ON cs.id = r.campaign_id JOIN stock_lines b ON b.id = a.inventory_balance_id
                GROUP BY a.campaign_registration_id
            ), facts AS (
                SELECT r.id,
                       r.campaign_id, r.registered_at, r.status, r.validation_status, r.delivery_point_id,
                       coalesce(o.sector_id, child.sector_id) AS sector_id, s.name AS territory,
                       r.organization_id, o.name AS organization, o.type AS organization_type,
                       case child.sex when 'F' then 'F' when 'M' then 'M' else 'unknown' end AS sex,
                       $age AS age_years,
                       coalesce(r.age_reference_on, c.starts_on, (r.registered_at at time zone 'America/Santiago')::date) AS age_reference,
                       child.id IN (SELECT child_id FROM match_children) AS possible,
                       (coalesce(r.validation_status = 'duplicate', false) OR child.municipal_canonical_id IS NOT NULL
                            OR coalesce(child.duplicate_review_status = 'duplicado_confirmado', false)) AS confirmed_duplicate,
                       award.delivery_id IS NOT NULL AS has_effective_award, d.delivered_at,
                       coalesce(items.units, 0) AS delivered_units,
                       coalesce(a.assigned, 0) AS assigned, coalesce(a.reserved, 0) AS reserved,
                       coalesce(a.usable_reserved, 0) AS usable_reserved
                FROM campaign_registrations r
                JOIN campaign_scope cs ON cs.id = r.campaign_id
                JOIN campaigns c ON c.id = r.campaign_id JOIN children child ON child.id = r.child_id
                LEFT JOIN organizations o ON o.id = r.organization_id
                LEFT JOIN sectors s ON s.id = coalesce(o.sector_id, child.sector_id)
                LEFT JOIN campaign_effective_awards award ON award.campaign_id = r.campaign_id
                    AND award.child_id = coalesce(child.municipal_canonical_id, child.id)
                LEFT JOIN deliveries d ON d.id = award.delivery_id AND d.campaign_registration_id = r.id
                LEFT JOIN LATERAL (SELECT sum(quantity) AS units FROM delivery_items WHERE delivery_id = d.id) items ON true
                LEFT JOIN assignment_totals a ON a.campaign_registration_id = r.id
            ), classified AS MATERIALIZED (
                SELECT *, CASE WHEN age_years BETWEEN 0 AND 3 THEN '0-3' WHEN age_years BETWEEN 4 AND 7 THEN '4-7'
                               WHEN age_years BETWEEN 8 AND 10 THEN '8-10' ELSE 'unknown' END AS age_group,
                       status <> 'anulado' AND NOT confirmed_duplicate AS preliminary,
                       status <> 'anulado' AND NOT confirmed_duplicate AND NOT possible
                           AND coalesce(validation_status = 'validated', false) AS validated,
                       status = 'anulado' OR confirmed_duplicate OR possible
                           OR coalesce(validation_status <> 'validated', false) AS blocked
                FROM facts
            ), selected AS MATERIALIZED (
                SELECT f.*, delivered_at IS NOT NULL AND ($deliveryPeriod) AS in_delivery_period
                FROM classified f WHERE $cohort
            )
            SQL;

        return [$cte, [$campaign->id, ...$deliveryBindings, ...$bindings]];
    }

    private function cohortConditions(array $filters): array
    {
        [$conditions, $bindings] = $this->period($filters, 'registration', 'f.registered_at');
        foreach (['sector_id', 'organization_id', 'organization_type', 'sex', 'age_group', 'status', 'point_id'] as $key) {
            if (isset($filters[$key])) {
                $column = $key === 'point_id' ? 'delivery_point_id' : $key;
                $conditions[] = "f.$column = ?";
                $bindings[] = $filters[$key];
            }
        }
        if (isset($filters['validation_status'])) {
            match ($filters['validation_status']) {
                'legacy' => $conditions[] = 'f.validation_status IS NULL',
                'matches' => $conditions[] = 'f.possible',
                'duplicate' => $conditions[] = 'f.confirmed_duplicate',
                default => [$conditions[], $bindings[]] = ['f.validation_status = ?', $filters['validation_status']],
            };
        }

        return [$conditions, $bindings];
    }

    private function period(array $filters, string $prefix, string $column): array
    {
        $conditions = $bindings = [];
        if (isset($filters[$prefix.'_from'])) {
            $conditions[] = "$column >= (CAST(? AS date)::timestamp AT TIME ZONE 'America/Santiago')";
            $bindings[] = $filters[$prefix.'_from'];
        }
        if (isset($filters[$prefix.'_to'])) {
            $conditions[] = "$column < ((CAST(? AS date) + 1)::timestamp AT TIME ZONE 'America/Santiago')";
            $bindings[] = $filters[$prefix.'_to'];
        }

        return [$conditions, $bindings];
    }

    private function percentage(int $numerator, int $denominator): float
    {
        return $denominator > 0 ? round($numerator * 100 / $denominator, 1) : 0;
    }
}

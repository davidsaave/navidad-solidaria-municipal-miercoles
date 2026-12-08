<?php

namespace App\Services;

use App\Models\Campaign;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class MunicipalAccountability
{
    public function __construct(private readonly MunicipalPlanning $planning) {}

    public function preview(Campaign $campaign, array $filters): array
    {
        $data = $this->planning->snapshot($campaign, $filters);
        $data['annulments'] = $this->deliveries($campaign, $filters, true)->count();
        $reconciliation = DB::query()->fromSub($this->inventory(), 'balances')
            ->selectRaw('count(*) AS lines, count(*) FILTER (WHERE opening_physical IS NULL) AS insufficient_history')
            ->selectRaw('coalesce(sum(physical_difference), 0) AS physical_difference, coalesce(sum(reserved_difference), 0) AS reserved_difference')
            ->selectRaw('count(*) FILTER (WHERE physical_difference <> 0 OR reserved_difference <> 0 OR reservation_difference <> 0 OR ledger_gaps > 0 OR unlinked_movements > 0 OR reserved > physical OR physical < 0) AS inconsistent_lines')
            ->first();
        $data['reconciliation'] = (object) array_map('intval', (array) $reconciliation);
        $data['territorial_difference'] = $data['totals']['registered'] - collect($data['groups']['territory'] ?? [])->sum('registered');
        $data['delivery_warnings'] = $this->deliveries($campaign, $filters, false)->where(function (Builder $query): void {
            $query->whereNull('receipt.id')->orWhereNull('receipt.signature_storage_key')
                ->orWhereNotExists(DB::table('delivery_items as evidence_items')->whereColumn('evidence_items.delivery_id', 'd.id'));
        })->count();

        return $data;
    }

    public function sheets(Campaign $campaign, array $filters, array $data): array
    {
        $cohort = $this->planning->selectedIds($campaign, $filters);
        $beneficiaries = DB::table('campaign_registrations as r')
            ->join('children as child', 'child.id', '=', 'r.child_id')
            ->join('campaigns as c', 'c.id', '=', 'r.campaign_id')
            ->join('delivery_points as p', 'p.id', '=', 'r.delivery_point_id')
            ->leftJoin('organizations as o', 'o.id', '=', 'r.organization_id')
            ->leftJoin('sectors as s', 's.id', '=', DB::raw('coalesce(o.sector_id, child.sector_id)'))
            ->select('r.id', 'r.code', 's.name as territory', 'o.name as organization', 'p.name as point', 'child.sex', 'r.status', 'r.validation_status')
            ->selectRaw("case when child.rut_hmac is null then 'Sin RUT ni IPE registrado' when child.document_type = 'ipe' then 'Identificado con IPE' else '' end as identity_warning")
            ->selectRaw(CampaignReporting::REGISTRATION_AGE.' as age')
            ->selectRaw("(r.registered_at AT TIME ZONE 'America/Santiago')::date as registered");
        $deliveryRows = fn (bool $voided) => $this->rows($this->deliveries($campaign, $filters, $voided), 'd.id', [
            'code', 'receipt_uuid', 'point', 'delivered', 'voided', 'quantity', 'has_signature',
        ]);
        $groups = function (string $group) use ($data): iterable {
            foreach ($data['groups'][$group] ?? [] as $item) {
                yield [
                    $item['territory'] ?? 'Sin territorio', $item['organization'] ?? 'Sin organización', $item['organization_type'] ?? '',
                    $item['age_group'] ?? '', $item['sex'] ?? '', $item['registered'], $item['preliminary'], $item['validated'],
                    $item['needs_review'], $item['effective_deliveries'], $item['validated_pending'],
                ];
            }
        };
        $groupColumns = ['Territorio', 'Organización', 'Tipo', 'Rango', 'Sexo', 'Inscripciones', 'Demanda preliminar', 'Validados', 'Por revisar', 'Entregas efectivas', 'Pendientes validados'];
        $inventoryColumns = [
            'point', 'sku', 'toy', 'opening_physical', 'opening_reserved', 'receipts', 'replenishments', 'transfers', 'adjustments',
            'deliveries', 'reversals', 'reservations', 'releases', 'physical', 'reserved', 'available',
            'expected_physical', 'expected_reserved', 'physical_difference', 'reserved_difference', 'reservation_difference', 'ledger_gaps', 'unlinked_movements',
        ];
        $totals = $data['totals'];
        $inventory = $data['inventory'];
        $reconciliation = $data['reconciliation'];
        $summary = [
            ['Inscripciones', $totals['registered']], ['Beneficiarios únicos identificados', $totals['unique_beneficiaries']],
            ['Beneficiarios validados', $totals['validated']], ['Pendientes de revisión', $totals['needs_review']],
            ['Duplicados confirmados', $totals['confirmed_duplicates']], ['Regalos requeridos validados', $totals['validated']],
            ['Regalos asignados', $totals['assigned']], ['Unidades entregadas en el periodo', $totals['delivered_units']],
            ['Beneficiarios validados pendientes', $totals['validated_pending']], ['Entregas anuladas', $data['annulments']],
            ['Existencias físicas compartidas', $inventory['physical']], ['Reservadas', $inventory['reserved']], ['Disponibles', $inventory['available']],
            ['Reservas bloqueadas', $inventory['blocked_reserved']], ['Reservas de otras campañas', $inventory['other_campaign_reservations']],
            ['Diferencia física', (int) $reconciliation->physical_difference], ['Diferencia reservada', (int) $reconciliation->reserved_difference],
            ['Saldos con inconsistencias', (int) $reconciliation->inconsistent_lines], ['Saldos sin historial', (int) $reconciliation->insufficient_history],
            ['Entregas sin ítem, comprobante o firma', $data['delivery_warnings']],
            ['Diferencia por subtotales territoriales', $data['territorial_difference']],
        ];
        $locations = DB::query()->fromSub($this->inventory(), 'lines')->select('point')->groupBy('point')->orderBy('point')
            ->selectRaw('sum(physical) as physical, sum(reserved) as reserved, sum(available) as available, sum(transfers) as transfers, sum(physical_difference) as difference')
            ->cursor()->map(fn ($line) => [$line->point, (int) $line->physical, (int) $line->reserved, (int) $line->available,
                (int) $line->transfers, isset($line->difference) ? (int) $line->difference : null]);
        $movementQuery = DB::table('inventory_movements as m')
            ->join('inventory_balances as b', 'b.id', '=', 'm.inventory_balance_id')
            ->join('toys as t', 't.id', '=', 'b.toy_id')->leftJoin('delivery_points as p', 'p.id', '=', 'b.delivery_point_id')
            ->select('m.id', 't.sku', 'm.movement_type', 'm.on_hand_delta', 'm.reserved_delta', 'm.on_hand_after', 'm.reserved_after')
            ->selectRaw("coalesce(p.name, 'Bodega central') as point, (m.occurred_at AT TIME ZONE 'America/Santiago') as registered");
        $beneficiaryFields = ['code', 'territory', 'organization', 'point', 'registered', 'age', 'sex', 'status', 'validation_status', 'identity_warning'];

        return [
            'Resumen general' => [['Indicador', 'Valor'], $summary],
            'Beneficiarios' => [['Inscripción', 'Territorio', 'Organización', 'Punto', 'Fecha de registro', 'Edad', 'Sexo', 'Estado', 'Validación', 'Advertencia'], $this->beneficiaryRows($beneficiaries, $cohort, $beneficiaryFields)],
            'Territorios' => [$groupColumns, $groups('territory')],
            'Organizaciones' => [$groupColumns, $groups('organization')],
            'Edad y sexo' => [$groupColumns, $groups('demographic')],
            'Entregas efectivas' => [['Inscripción', 'Comprobante', 'Punto', 'Fecha efectiva', 'Fecha de anulación', 'Unidades', 'Tiene firma'], $deliveryRows(false)],
            'Entregas pendientes' => [['Inscripción', 'Territorio', 'Organización', 'Punto', 'Fecha de registro', 'Edad', 'Sexo', 'Estado', 'Validación', 'Advertencia'],
                $this->beneficiaryRows($beneficiaries, $this->planning->selectedIds($campaign, $filters, pendingOnly: true), $beneficiaryFields)],
            'Anulaciones' => [['Inscripción', 'Comprobante', 'Punto', 'Fecha original', 'Fecha de anulación', 'Unidades', 'Tiene firma'], $deliveryRows(true)],
            'Inventario' => [['Ubicación', 'SKU', 'Juguete', 'Apertura física', 'Apertura reservada', 'Recepciones', 'Reposiciones', 'Traslados netos',
                'Ajustes netos', 'Entregas físicas', 'Reversiones físicas', 'Reservas', 'Liberaciones', 'Stock físico', 'Stock reservado', 'Disponible',
                'Físico esperado', 'Reservado esperado', 'Diferencia física', 'Diferencia reservada', 'Diferencia de asignaciones', 'Saltos en historial', 'Movimientos sin vínculo'],
                $this->rows($this->inventory(), 'b.id', $inventoryColumns)],
            'Conciliación' => [['Control', 'Valor'], array_map(fn ($key, $value) => [$key, (int) $value], array_keys((array) $reconciliation), array_values((array) $reconciliation))],
            'Saldos por ubicación' => [['Ubicación', 'Físico', 'Reservado', 'Disponible', 'Traslados netos', 'Diferencia física conocida'], $locations],
            'Movimientos' => [['ID', 'Fecha', 'Ubicación', 'SKU', 'Tipo', 'Variación física', 'Variación reservada', 'Saldo físico posterior', 'Saldo reservado posterior'],
                $this->rows($movementQuery, 'm.id', ['id', 'registered', 'point', 'sku', 'movement_type', 'on_hand_delta', 'reserved_delta', 'on_hand_after', 'reserved_after'])],
            'Validaciones' => [['Estado', 'Inscripciones'], [
                ['Pendientes', $totals['pending_validation']], ['Observadas', $totals['observed']], ['Coincidencias abiertas', $totals['possible_duplicates']],
                ['Duplicados confirmados', $totals['confirmed_duplicates']], ['Históricas sin decisión', $totals['historical']], ['Anuladas', $totals['cancelled']],
            ]],
            'Series temporales' => [['Serie', 'Fecha civil', 'Cantidad', 'Acumulado'], $this->series($cohort, $data)],
            'Metodología' => [['Campo', 'Valor'], [
                ['Campaña', $campaign->name], ['Año', $campaign->year], ['Corte de la instantánea', $data['generated_at']], ['Zona horaria', 'America/Santiago'],
                ['Filtros', json_encode($filters, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)],
                ['Inventario', 'Compartido entre campañas. Apertura inferida del primer movimiento registrado.'],
                ['Físico esperado', 'Apertura más suma de variaciones físicas. Los traslados identificados se presentan netos.'],
                ['Reservado esperado', 'Apertura más suma de variaciones reservadas.'],
                ['Disponible', 'Físico registrado menos reservado registrado.'],
                ['Históricos', 'Una apertura vacía indica ausencia de movimientos para verificar el saldo.'],
                ['Entregas', 'La hoja de anulaciones usa fecha de anulación. Las series efectivas excluyen las anuladas.'],
            ]],
        ];
    }

    private function deliveries(Campaign $campaign, array $filters, bool $voided): Builder
    {
        $column = $voided ? 'd.voided_at' : 'd.delivered_at';
        $query = DB::table('deliveries as d')->join('campaign_registrations as r', 'r.id', '=', 'd.campaign_registration_id')
            ->join('delivery_points as p', 'p.id', '=', 'r.delivery_point_id')
            ->leftJoin('delivery_receipts as receipt', 'receipt.delivery_id', '=', 'd.id')
            ->whereIn('r.id', $this->planning->selectedIds($campaign, $filters))
            ->where('d.status', $voided ? 'anulada' : 'entregada')->select('d.id', 'r.code', 'p.name as point', 'receipt.receipt_uuid')
            ->selectRaw("(d.delivered_at AT TIME ZONE 'America/Santiago')::date as delivered, (d.voided_at AT TIME ZONE 'America/Santiago')::date as voided")
            ->selectRaw("case when receipt.signature_storage_key is null then 'No' else 'Sí' end as has_signature")
            ->selectSub(DB::table('delivery_items as di')->whereColumn('di.delivery_id', 'd.id')->selectRaw('coalesce(sum(di.quantity), 0)'), 'quantity');
        if (! $voided) {
            $query->whereExists(DB::table('campaign_effective_awards as award')->whereColumn('award.delivery_id', 'd.id'));
        }
        if (isset($filters['delivery_from'])) {
            $query->whereRaw("($column AT TIME ZONE 'America/Santiago')::date >= ?", [$filters['delivery_from']]);
        }
        if (isset($filters['delivery_to'])) {
            $query->whereRaw("($column AT TIME ZONE 'America/Santiago')::date <= ?", [$filters['delivery_to']]);
        }

        return $query;
    }

    private function inventory(): Builder
    {
        $history = DB::table('inventory_movements')->select('*')
            ->selectRaw('lag(on_hand_after) over (partition by inventory_balance_id order by id) AS previous_physical, lag(reserved_after) over (partition by inventory_balance_id order by id) AS previous_reserved')
            ->selectRaw('row_number() over (partition by inventory_balance_id order by id) AS first_movement');
        $ledger = DB::query()->fromSub($history, 'm')->groupBy('inventory_balance_id')->select('inventory_balance_id')
            ->selectRaw('max(on_hand_after - on_hand_delta) filter (where first_movement = 1) as opening_physical, max(reserved_after - reserved_delta) filter (where first_movement = 1) as opening_reserved')
            ->selectRaw('sum(on_hand_delta) as physical_delta, sum(reserved_delta) as reserved_delta')
            ->selectRaw("coalesce(sum(on_hand_delta) filter (where movement_type = 'recepcion'),0) as receipts,
                coalesce(sum(on_hand_delta) filter (where movement_type = 'ajuste' and reason = 'Entrada a bodega central'),0) as replenishments,
                coalesce(sum(on_hand_delta) filter (where movement_type = 'ajuste' and reason like 'Distribución de bodega central al punto %'),0) as transfers,
                coalesce(sum(on_hand_delta) filter (where movement_type = 'ajuste' and coalesce(reason,'') not like 'Distribución de bodega central al punto %' and coalesce(reason,'') <> 'Entrada a bodega central'),0) as adjustments,
                coalesce(sum(on_hand_delta) filter (where movement_type = 'entrega'),0) as deliveries,
                coalesce(sum(on_hand_delta) filter (where movement_type = 'reversion_entrega'),0) as reversals,
                coalesce(sum(reserved_delta) filter (where movement_type = 'reserva'),0) as reservations,
                coalesce(sum(reserved_delta) filter (where movement_type = 'liberacion_reserva'),0) as releases")
            ->selectRaw('count(*) filter (where first_movement > 1 and (previous_physical + on_hand_delta <> on_hand_after or previous_reserved + reserved_delta <> reserved_after)) as ledger_gaps')
            ->selectRaw("count(*) filter (where (movement_type = 'recepcion' and purchase_receipt_item_id is null)
                or (movement_type in ('reserva','liberacion_reserva','entrega','reversion_entrega') and toy_assignment_id is null)
                or (movement_type in ('entrega','reversion_entrega') and delivery_id is null)
                or (movement_type = 'reversion_entrega' and reversal_of_movement_id is null)) as unlinked_movements");
        $reservations = DB::table('toy_assignments')->where('status', 'reservado')->groupBy('inventory_balance_id')
            ->select('inventory_balance_id')->selectRaw('sum(quantity) as units');

        return DB::table('inventory_balances as b')->join('toys as t', 't.id', '=', 'b.toy_id')
            ->leftJoin('delivery_points as p', 'p.id', '=', 'b.delivery_point_id')
            ->leftJoinSub($ledger, 'l', 'l.inventory_balance_id', '=', 'b.id')
            ->leftJoinSub($reservations, 'a', 'a.inventory_balance_id', '=', 'b.id')
            ->select('b.id', 't.sku', 't.name as toy', 'b.on_hand_quantity as physical', 'b.reserved_quantity as reserved',
                'l.opening_physical', 'l.opening_reserved', 'l.receipts', 'l.replenishments', 'l.transfers', 'l.adjustments',
                'l.deliveries', 'l.reversals', 'l.reservations', 'l.releases', 'l.ledger_gaps', 'l.unlinked_movements')
            ->selectRaw("coalesce(p.name, 'Bodega central') as point, b.on_hand_quantity - b.reserved_quantity as available")
            ->selectRaw('l.opening_physical + l.physical_delta as expected_physical, l.opening_reserved + l.reserved_delta as expected_reserved')
            ->selectRaw('b.on_hand_quantity - l.opening_physical - l.physical_delta as physical_difference,
                b.reserved_quantity - l.opening_reserved - l.reserved_delta as reserved_difference,
                b.reserved_quantity - coalesce(a.units, 0) as reservation_difference');
    }

    private function beneficiaryRows(Builder $query, Builder $cohort, array $columns): iterable
    {
        foreach ((clone $cohort)->orderBy('id')->cursor()->chunk(500) as $batch) {
            $ids = $batch->pluck('id')->all();
            yield from $this->rows((clone $query)->whereIn('r.id', $ids), 'r.id', $columns);
        }
    }

    private function rows(Builder $query, string $id, array $columns): iterable
    {
        foreach ($query->lazyById(500, $id, 'id') as $row) {
            yield array_map(static function (string $column) use ($row) {
                $value = $row->{$column};
                if ($column === 'id' && isset($value)) {
                    return (string) $value;
                }
                if (isset($value) && in_array($column, ['registered', 'delivered', 'voided'], true)) {
                    return new \DateTimeImmutable($value, new \DateTimeZone('America/Santiago'));
                }
                if (isset($value) && in_array($column, ['opening_physical', 'opening_reserved', 'receipts', 'replenishments', 'transfers',
                    'adjustments', 'deliveries', 'reversals', 'reservations', 'releases', 'expected_physical', 'expected_reserved',
                    'physical_difference', 'reserved_difference', 'reservation_difference', 'ledger_gaps', 'unlinked_movements', 'quantity'], true)) {
                    return (int) $value;
                }

                return $value;
            }, $columns);
        }
    }

    private function series(Builder $cohort, array $data): iterable
    {
        foreach (['Inscripciones' => $data['registrations_by_date'], 'Entregas efectivas' => $data['deliveries_by_date']] as $label => $rows) {
            $accumulated = 0;
            foreach ($rows as $row) {
                $accumulated += $row['value'];
                yield [$label, new \DateTimeImmutable($row['label']), $row['value'], $accumulated];
            }
        }
        foreach (['Validaciones' => ['municipal_registration_decisions', 'decided_at', 'decision', 'validated'],
            'Asignaciones' => ['toy_assignments', 'reserved_at', null, null],
            'Anulaciones' => ['deliveries', 'voided_at', 'status', 'anulada']] as $label => [$table, $date, $column, $status]) {
            $rows = DB::table($table)->whereIn('campaign_registration_id', $cohort)->whereNotNull($date)
                ->when($column, fn (Builder $query) => $query->where($column, $status))
                ->selectRaw("($date AT TIME ZONE 'America/Santiago')::date as day, count(*) as units")->groupBy('day')->orderBy('day')->get();
            $accumulated = 0;
            foreach ($rows as $row) {
                $accumulated += (int) $row->units;
                yield [$label, new \DateTimeImmutable($row->day), (int) $row->units, $accumulated];
            }
        }
    }
}

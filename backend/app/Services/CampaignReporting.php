<?php

namespace App\Services;

use App\Enums\AssignmentStatus;
use App\Enums\DeliveryStatus;
use App\Enums\InventoryMovementType;
use App\Enums\PurchaseStatus;
use App\Enums\RegistrationStatus;
use App\Models\Campaign;
use App\Models\CampaignRegistration;
use App\Models\InventoryBalance;
use App\Models\InventoryMovement;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReceipt;
use App\Models\RegistrationRejectionRequest;
use App\Models\Toy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CampaignReporting
{
    public const PERMISSIONS = [
        'registrations' => ['campaign_registrations.view'],
        'assignments' => ['inventory.manage', 'campaign_registrations.view'],
        'deliveries' => ['deliveries.register', 'deliveries.receipts.view'],
        'inventory' => ['inventory.manage'],
        'movements' => ['inventory.manage'],
    ];

    public const LABELS = [
        'registrations' => 'Inscripciones',
        'assignments' => 'Asignaciones',
        'deliveries' => 'Entregas',
        'inventory' => 'Inventario actual',
        'movements' => 'Movimientos de inventario',
    ];

    private const COLUMNS = [
        'registrations' => ['id', 'date', 'sector', 'point', 'status', 'age_group', 'sex', 'document_type', 'validation_status'],
        'assignments' => ['id', 'registration_id', 'date', 'sector', 'point', 'sku', 'toy', 'quantity', 'status'],
        'deliveries' => ['id', 'registration_id', 'date', 'sector', 'point', 'quantity', 'status'],
        'inventory' => ['sector', 'point', 'sku', 'toy', 'physical', 'reserved', 'available', 'minimum', 'status'],
        'movements' => ['id', 'date', 'sector', 'point', 'sku', 'toy', 'physical_delta', 'reserved_delta', 'status'],
    ];

    private const HEADERS = [
        'id' => 'ID', 'registration_id' => 'ID inscripción', 'purchase_id' => 'ID compra',
        'date' => 'Fecha (UTC)', 'sector' => 'Sector', 'point' => 'Punto de entrega',
        'age_group' => 'Rango de edad', 'sex' => 'Sexo', 'document_type' => 'Tipo de documento', 'validation_status' => 'Validación municipal',
        'status' => 'Estado', 'sku' => 'SKU', 'toy' => 'Juguete', 'quantity' => 'Unidades',
        'physical' => 'Stock físico', 'reserved' => 'Reservado', 'available' => 'Disponible',
        'minimum' => 'Mínimo', 'physical_delta' => 'Variación física', 'reserved_delta' => 'Variación reservada',
        'subtotal_clp' => 'Neto (CLP)', 'vat_clp' => 'IVA (CLP)', 'total_clp' => 'Total (CLP)',
        'received_total_clp' => 'Recibido (CLP)',
    ];

    public const REGISTRATION_AGE = 'extract(year from age(coalesce(r.age_reference_on, c.starts_on, (r.registered_at at time zone \'America/Santiago\')::date)::timestamp, child.birth_date::timestamp))::integer';

    private const AGE_GROUP = 'case when age_years between 0 and 3 then \'0-3\' when age_years between 4 and 7 then \'4-7\' when age_years between 8 and 10 then \'8-10\' end';

    private const AVAILABLE = 'b.on_hand_quantity - b.reserved_quantity';

    public function __construct(private readonly PurchasePricingService $pricing) {}

    public function columns(string $report): array
    {
        return array_intersect_key(
            array_replace(array_flip(self::COLUMNS[$report]), self::HEADERS),
            array_flip(self::COLUMNS[$report]),
        );
    }

    public function statuses(string $report): array
    {
        return match ($report) {
            'registrations' => array_column(RegistrationStatus::cases(), 'value'),
            'assignments' => array_column(AssignmentStatus::cases(), 'value'),
            'deliveries' => array_column(DeliveryStatus::cases(), 'value'),
            'inventory' => ['disponible', 'bajo', 'agotado'],
            'movements' => array_column(InventoryMovementType::cases(), 'value'),
            'purchases' => array_column(PurchaseStatus::cases(), 'value'),
            'costs' => array_values(array_diff(array_column(PurchaseStatus::cases(), 'value'), [PurchaseStatus::Cancelled->value])),
            default => [],
        };
    }

    public function filters(string $report): array
    {
        $columns = self::COLUMNS[$report];

        return [
            'campaign' => $report !== 'inventory',
            'sector' => in_array('sector', $columns, true),
            'point' => in_array('point', $columns, true),
            'date' => in_array('date', $columns, true),
            'statuses' => $this->statuses($report),
        ];
    }

    public function rows(string $report, array $filters): Builder
    {
        $campaign = $filters['campaign_id'] ?? null;
        $query = match ($report) {
            'registrations' => $this->registrations($campaign)
                ->join('children as child', 'child.id', '=', 'r.child_id')->join('campaigns as c', 'c.id', '=', 'r.campaign_id')
                ->select('r.id', 'r.status', 'child.sex', 'child.document_type', 'r.validation_status')->selectRaw('r.registered_at as occurred_at, '.self::REGISTRATION_AGE.' as age_years')
                ->addSelect('s.name as sector', 'p.name as point'),
            'assignments' => $this->assignments($campaign)
                ->select('a.id', 'a.status', 'a.quantity', 'r.id as registration_id', 't.sku', 't.name as toy')
                ->selectRaw('a.reserved_at as occurred_at')->addSelect('s.name as sector', 'p.name as point'),
            'deliveries' => $this->deliveries($campaign)
                ->select('d.id', 'd.status', 'r.id as registration_id')
                ->selectSub(DB::table('delivery_items as di')->whereColumn('di.delivery_id', 'd.id')->selectRaw('sum(di.quantity)'), 'quantity')
                ->selectRaw('d.delivered_at as occurred_at')->addSelect('s.name as sector', 'p.name as point'),
            'inventory' => $this->balances()
                ->select('b.id as sort_id', DB::raw("coalesce(p.name, 'Bodega central') as point"), 's.name as sector', 't.sku', 't.name as toy',
                    'b.on_hand_quantity as physical', 'b.reserved_quantity as reserved', 'b.minimum_quantity as minimum')
                ->selectRaw(self::AVAILABLE.' as available')
                ->selectRaw('case when '.self::AVAILABLE." = 0 then 'agotado' when ".self::AVAILABLE." <= b.minimum_quantity then 'bajo' else 'disponible' end as status"),
            'movements' => $this->movements($campaign),
            'purchases' => $this->purchases($campaign),
            'receipts' => $this->receipts($campaign),
            'costs' => $this->costs($campaign),
        };

        if (isset($filters['sector_id'])) {
            $query->where('s.id', $filters['sector_id']);
        }
        if (isset($filters['point_id'])) {
            $query->where('p.id', $filters['point_id']);
        }

        $rows = DB::query()->fromSub($query, 'report_rows');
        if ($report === 'registrations') {
            $rows->select('*')->selectRaw(self::AGE_GROUP.' as age_group');
        }
        if (isset($filters['status'])) {
            $rows->where('status', $filters['status']);
        }
        if (in_array('date', self::COLUMNS[$report], true)) {
            // Explicit UTC offsets keep comparisons independent of PostgreSQL's session time zone.
            if (isset($filters['from'])) {
                $rows->where('occurred_at', '>=', $report === 'purchases' ? $filters['from'] : $filters['from'].'T00:00:00Z');
            }
            if (isset($filters['to'])) {
                $rows->where('occurred_at', '<', Carbon::parse($filters['to'], 'UTC')->addDay()
                    ->format($report === 'purchases' ? 'Y-m-d' : 'Y-m-d\\TH:i:sP'));
            }
        }

        return $rows->orderByDesc(match ($report) {
            'inventory' => 'sort_id',
            'costs' => 'status',
            default => 'id',
        });
    }

    public function project(string $report, object $row): array
    {
        $values = [];
        foreach (self::COLUMNS[$report] as $column) {
            $values[$column] = match ($column) {
                'date' => $row->occurred_at === null ? null : Carbon::parse($row->occurred_at, 'UTC')->utc()->format(
                    $report === 'purchases' ? 'Y-m-d' : 'Y-m-d H:i:s',
                ),
                'quantity' => (int) $row->quantity,
                // CR-04: solo el tipo de documento (RUT o IPE), nunca su número.
                'document_type' => match ($row->document_type) {
                    'rut' => 'RUT',
                    'ipe' => 'IPE',
                    default => 'Sin documento',
                },
                default => $row->{$column},
            };
        }

        return $values;
    }

    public function summary(Campaign $campaign): array
    {
        $cancelled = RegistrationStatus::Cancelled->value;
        $row = DB::selectOne(<<<'SQL'
            select
                (select count(distinct r.child_id) from campaign_registrations r where r.campaign_id = :c1 and r.status <> :x1) as enrolled,
                (select count(*) from campaign_registrations r where r.campaign_id = :c2 and r.status <> :x2 and r.validation_status = 'validated') as validated,
                (select coalesce(sum(b.on_hand_quantity - b.reserved_quantity), 0) from inventory_balances b) as available,
                (select coalesce(sum(a.quantity), 0) from toy_assignments a join campaign_registrations r on r.id = a.campaign_registration_id
                    where r.campaign_id = :c3 and a.status in (:reserved1, :delivered1)) as assigned,
                (select coalesce(sum(a.quantity), 0) from toy_assignments a join campaign_registrations r on r.id = a.campaign_registration_id
                    where r.campaign_id = :c4 and a.status = :delivered2) as delivered,
                (select count(distinct r.id) from toy_assignments a join campaign_registrations r on r.id = a.campaign_registration_id
                    where r.campaign_id = :c5 and r.status = :toy_assigned and a.status = :reserved2) as pending
            SQL, [
            'c1' => $campaign->id, 'c2' => $campaign->id, 'c3' => $campaign->id, 'c4' => $campaign->id, 'c5' => $campaign->id,
            'x1' => $cancelled, 'x2' => $cancelled,
            'reserved1' => AssignmentStatus::Reserved->value, 'reserved2' => AssignmentStatus::Reserved->value,
            'delivered1' => AssignmentStatus::Delivered->value, 'delivered2' => AssignmentStatus::Delivered->value,
            'toy_assigned' => RegistrationStatus::ToyAssigned->value,
        ]);

        return [
            'campaign' => $campaign->only(['id', 'name', 'year', 'status']),
            'indicators' => array_map(intval(...), (array) $row),
        ];
    }

    public function dashboard(Campaign $campaign): array
    {
        $registrations = $this->registrations($campaign->id)->where('r.status', '!=', RegistrationStatus::Cancelled->value);
        $assignments = $this->assignments($campaign->id);
        $deliveries = $this->deliveries($campaign->id);
        $currentDeliveries = (clone $deliveries)->where('d.status', DeliveryStatus::Delivered->value);
        $age = self::REGISTRATION_AGE;
        $byAge = (clone $assignments)->whereIn('a.status', [AssignmentStatus::Reserved->value, AssignmentStatus::Delivered->value])
            ->join('children as child', 'child.id', '=', 'r.child_id')
            ->join('campaigns as c', 'c.id', '=', 'r.campaign_id')
            ->selectRaw("$age as label, sum(a.quantity) as value")->groupByRaw($age)->orderBy('label')->get();

        $registrationAges = (clone $registrations)->join('children as child', 'child.id', '=', 'r.child_id')
            ->join('campaigns as c', 'c.id', '=', 'r.campaign_id')->selectRaw(self::REGISTRATION_AGE.' as age_years');
        $sexGroups = (clone $registrations)->join('children as child', 'child.id', '=', 'r.child_id')
            ->selectRaw("case child.sex when 'F' then 'Femenino' when 'M' then 'Masculino' else 'Sin informar' end as label, count(*) as value")
            ->groupBy('label')->orderBy('label')->get();
        $ageGroups = DB::query()->fromSub($registrationAges, 'registration_ages')
            ->selectRaw(self::AGE_GROUP.' as label, count(*) as value')->groupBy('label')->orderBy('label')->get();
        $pending = (clone $assignments)->where('r.status', RegistrationStatus::ToyAssigned->value)
            ->where('a.status', AssignmentStatus::Reserved->value)->distinct()->count('r.id');
        $assignmentStates = $assignments->selectRaw('a.status as label, sum(a.quantity) as value')
            ->groupBy('a.status')->orderBy('label')->get();
        $deliveryStates = $deliveries->selectRaw('d.status as label, count(*) as value')->groupBy('d.status')->orderBy('label')->get();
        $enrolled = (clone $registrations)->distinct()->count('r.child_id');
        $delivered = (int) ($deliveryStates->firstWhere('label', DeliveryStatus::Delivered->value)->value ?? 0);
        $deliveredChildren = (clone $currentDeliveries)->where('r.status', '!=', RegistrationStatus::Cancelled->value)
            ->distinct()->count('r.child_id');
        $stock = $this->balances()->selectRaw('coalesce(sum(b.on_hand_quantity), 0) as physical, coalesce(sum(b.reserved_quantity), 0) as reserved')
            ->selectRaw('coalesce(sum('.self::AVAILABLE.'), 0) as available')
            ->selectRaw('count(*) filter (where '.self::AVAILABLE.' between 1 and b.minimum_quantity) as low')
            ->selectRaw('count(*) filter (where '.self::AVAILABLE.' = 0) as out')->first();
        $availability = Toy::query()->select('id')
            ->withSum('inventoryBalances as physical', 'on_hand_quantity')
            ->withSum('inventoryBalances as reserved', 'reserved_quantity');
        $catalog = DB::query()->fromSub($availability, 'toy_stock')
            ->selectRaw('count(*) filter (where coalesce(physical, 0) > coalesce(reserved, 0)) as available_toys')
            ->selectRaw('count(*) filter (where coalesce(physical, 0) = coalesce(reserved, 0)) as depleted_toys')
            ->first();
        $requests = RegistrationRejectionRequest::query()
            ->whereHas('registration', fn ($query) => $query->where('campaign_id', $campaign->id))
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            'campaign' => $campaign->only(['id', 'name', 'year']),
            'indicators' => [
                'enrolled' => $enrolled,
                'assigned' => (int) $assignmentStates->whereIn('label', [AssignmentStatus::Reserved->value, AssignmentStatus::Delivered->value])->sum('value'),
                'delivered' => $delivered,
                'pending' => $pending,
                'progress' => $enrolled ? round(100 * $deliveredChildren / $enrolled, 1) : 0,
                'requests' => [
                    'pending' => (int) ($requests[RegistrationRejectionRequest::PENDING] ?? 0),
                    'accepted' => (int) ($requests[RegistrationRejectionRequest::APPROVED] ?? 0),
                    'denied' => (int) ($requests[RegistrationRejectionRequest::DENIED] ?? 0),
                ],
                'stock' => array_map(intval(...), (array) $stock + (array) $catalog),
            ],
            'series' => [
                'registrations_by_sector' => $registrations->selectRaw('s.name as label, count(*) as value')->groupBy('s.id', 's.name')->orderBy('label')->get(),
                'deliveries_by_point' => (clone $currentDeliveries)->selectRaw('p.name as label, count(*) as value')->groupBy('p.id', 'p.name')->orderBy('label')->get(),
                'registrations_by_sex' => $sexGroups->map(fn ($row) => ['label' => $row->label, 'value' => (int) $row->value]),
                'registrations_by_age_group' => $ageGroups->map(fn ($row) => ['label' => $row->label ?? 'Sin rango', 'value' => (int) $row->value]),
                'toys_by_age' => $byAge->map(fn ($row) => ['label' => $row->label, 'value' => (int) $row->value]),
                'deliveries_by_date' => $currentDeliveries->selectRaw("(d.delivered_at at time zone 'UTC')::date as label, count(*) as value")->groupBy('label')->orderBy('label')->get(),
                'assignment_states' => $assignmentStates->map(fn ($row) => ['label' => $row->label, 'value' => (int) $row->value]),
                'delivery_states' => $deliveryStates,
                'inventory_by_point' => $this->balances()->selectRaw('p.name as label, sum('.self::AVAILABLE.') as value')
                    ->groupBy('p.id', 'p.name')->orderBy('label')->get()
                    ->map(fn ($row) => ['label' => $row->label, 'value' => (int) $row->value]),
            ],
        ];
    }

    private function registrations(int $campaign): Builder
    {
        return CampaignRegistration::query()->from('campaign_registrations as r')
            ->join('delivery_points as p', 'p.id', '=', 'r.delivery_point_id')
            ->join('sectors as s', 's.id', '=', 'p.sector_id')
            ->where('r.campaign_id', $campaign)->toBase();
    }

    private function assignments(int $campaign): Builder
    {
        return $this->registrations($campaign)->join('toy_assignments as a', 'a.campaign_registration_id', '=', 'r.id')
            ->join('inventory_balances as b', 'b.id', '=', 'a.inventory_balance_id')
            ->join('toys as t', 't.id', '=', 'b.toy_id');
    }

    private function deliveries(int $campaign): Builder
    {
        return $this->registrations($campaign)->join('deliveries as d', 'd.campaign_registration_id', '=', 'r.id');
    }

    private function balances(): Builder
    {
        return InventoryBalance::query()->from('inventory_balances as b')
            ->join('toys as t', 't.id', '=', 'b.toy_id')
            ->leftJoin('delivery_points as p', 'p.id', '=', 'b.delivery_point_id')
            ->leftJoin('sectors as s', 's.id', '=', 'p.sector_id')->toBase();
    }

    private function movements(?int $campaign): Builder
    {
        return InventoryMovement::query()->from('inventory_movements as m')
            ->join('inventory_balances as b', 'b.id', '=', 'm.inventory_balance_id')
            ->join('toys as t', 't.id', '=', 'b.toy_id')
            ->leftJoin('delivery_points as p', 'p.id', '=', 'b.delivery_point_id')
            ->leftJoin('sectors as s', 's.id', '=', 'p.sector_id')
            ->leftJoin('purchase_receipt_items as pri', 'pri.id', '=', 'm.purchase_receipt_item_id')
            ->leftJoin('purchases as po', 'po.id', '=', 'pri.purchase_id')
            ->leftJoin('toy_assignments as a', 'a.id', '=', 'm.toy_assignment_id')
            ->leftJoin('deliveries as d', 'd.id', '=', 'm.delivery_id')
            ->leftJoin('campaign_registrations as r', 'r.id', '=', DB::raw('coalesce(a.campaign_registration_id, d.campaign_registration_id)'))
            ->when($campaign === null,
                fn ($source) => $source->whereNull('r.campaign_id')->whereNull('po.campaign_id'),
                fn ($source) => $source->where(fn ($linked) => $linked->where('r.campaign_id', $campaign)->orWhere('po.campaign_id', $campaign)),
            )
            ->select('m.id', 'm.occurred_at', 'm.movement_type as status', 'm.on_hand_delta as physical_delta',
                'm.reserved_delta', DB::raw("coalesce(p.name, 'Bodega central') as point"), 's.name as sector', 't.sku', 't.name as toy')->toBase();
    }

    private function purchases(int $campaign): Builder
    {
        return $this->pricing->withAggregatedAmounts(Purchase::query()->from('purchases as po')
            ->leftJoin('purchase_items', 'purchase_items.purchase_id', '=', 'po.id')
            ->where('po.campaign_id', $campaign)->select('po.id', 'po.status', 'po.ordered_on as occurred_at')
            ->groupBy('po.id', 'po.status', 'po.ordered_on')->toBase());
    }

    private function receipts(int $campaign): Builder
    {
        return PurchaseReceipt::query()->from('purchase_receipts as pr')
            ->join('purchases as po', 'po.id', '=', 'pr.purchase_id')
            ->join('delivery_points as p', 'p.id', '=', 'pr.delivery_point_id')
            ->join('sectors as s', 's.id', '=', 'p.sector_id')
            ->join('purchase_receipt_items as pri', 'pri.purchase_receipt_id', '=', 'pr.id')
            ->join('purchase_items as pi', 'pi.id', '=', 'pri.purchase_item_id')
            ->where('po.campaign_id', $campaign)->whereNotNull('pri.posted_at')
            ->select('pr.id', 'pr.purchase_id', 'pr.received_at as occurred_at', 'p.name as point', 's.name as sector')
            ->selectRaw('sum(pri.quantity) as quantity, sum(pri.quantity::numeric * pi.unit_net_price_clp)::text as subtotal_clp')
            ->selectRaw('sum(pri.quantity::numeric * pi.unit_vat_clp)::text as vat_clp, sum(pri.quantity::numeric * pi.unit_total_clp)::text as total_clp')
            ->groupBy('pr.id', 'pr.purchase_id', 'pr.received_at', 'p.name', 's.name')->toBase();
    }

    private function costs(int $campaign): Builder
    {
        return $this->pricing->withAggregatedAmounts(PurchaseItem::query()->join('purchases as po', 'po.id', '=', 'purchase_items.purchase_id')
            ->where('po.campaign_id', $campaign)->where('po.status', '!=', PurchaseStatus::Cancelled->value)
            ->select('po.status')->groupBy('po.status')->toBase());
    }
}

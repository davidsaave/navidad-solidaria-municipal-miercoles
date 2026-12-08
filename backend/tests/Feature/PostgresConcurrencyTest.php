<?php

namespace Tests\Feature;

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\CampaignRegistration;
use App\Models\Child;
use App\Models\DeliveryPoint;
use App\Models\Guardian;
use App\Models\InventoryBalance;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptItem;
use App\Models\Sector;
use App\Models\Supplier;
use App\Models\Toy;
use App\Models\ToyCategory;
use App\Models\User;
use App\Services\ChildGuardianService;
use App\Services\DeliveryAuthorizationService;
use App\Services\GuardianRegistrationService;
use App\Services\InventoryService;
use App\Services\MunicipalWorkbook;
use App\Services\PurchaseReceivingService;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PostgresConcurrencyTest extends TestCase
{
    private User $actor;

    private Campaign $campaign;

    private Sector $sector;

    private DeliveryPoint $point;

    private ToyCategory $category;

    private Toy $toy;

    private InventoryBalance $balance;

    private ?Supplier $supplier = null;

    private ?Purchase $purchase = null;

    private ?PurchaseItem $purchaseItem = null;

    /** @var list<CampaignRegistration> */
    private array $registrations = [];

    /** @var list<Child> */
    private array $children = [];

    /** @var list<Guardian> */
    private array $guardians = [];

    /** @var list<string> */
    private array $guardianRuts = [];

    private array $deliveryOperators = [];

    protected function setUp(): void
    {
        parent::setUp();

        [$database, $username, $port] = match (config('database.connections.pgsql.database')) {
            'e1_disposable' => ['e1_disposable', 'e1_test', 56549],
            'navidad_solidaria_disposable_test' => ['navidad_solidaria_disposable_test', 'navidad_solidaria_test', 55432],
            default => ['navidad_solidaria_test', 'navidad_solidaria_test', 5432],
        };
        $identity = DB::selectOne('SELECT current_database() AS database, current_user AS username, inet_server_addr() AS address, inet_server_port() AS port');
        $this->assertSame('pgsql', config('database.default'));
        $this->assertSame('127.0.0.1', config('database.connections.pgsql.host'));
        $this->assertSame($database, config('database.connections.pgsql.database'));
        $this->assertSame($username, config('database.connections.pgsql.username'));
        $this->assertEmpty(config('database.connections.pgsql.url'));
        $this->assertSame($database, $identity->database);
        $this->assertSame($username, $identity->username);
        $this->assertSame('127.0.0.1', $identity->address);
        $this->assertSame($port, (int) $identity->port);

        $this->seed(RolePermissionSeeder::class);
        $this->actor = User::factory()->create();
        $this->actor->assignRole(RoleNames::ADMINISTRATOR);
        $this->sector = Sector::query()->create(['code' => 'CON-'.$this->token(), 'name' => 'Concurrency '.$this->token()]);
        $this->point = DeliveryPoint::query()->create(['sector_id' => $this->sector->id, 'code' => 'PT-'.$this->token(), 'name' => 'Concurrency point']);
        $year = random_int(2000, 9999);
        while (Campaign::query()->where('year', $year)->exists()) {
            $year = random_int(2000, 9999);
        }
        $this->campaign = Campaign::query()->create([
            'name' => 'Concurrency '.$this->token(), 'year' => $year, 'status' => CampaignStatus::Open, 'starts_on' => '2026-01-01',
        ]);
        $this->category = ToyCategory::query()->create(['name' => 'Concurrency '.$this->token()]);
        $this->toy = Toy::query()->create(['toy_category_id' => $this->category->id, 'sku' => 'SKU-'.$this->token(), 'name' => 'Concurrent toy']);
        $this->balance = InventoryBalance::query()->create([
            'toy_id' => $this->toy->id, 'delivery_point_id' => $this->point->id, 'on_hand_quantity' => 1, 'reserved_quantity' => 0,
        ]);
        $this->supplier = Supplier::query()->create(['legal_name' => 'Concurrency '.$this->token()]);
    }

    protected function tearDown(): void
    {
        if (isset($this->registrations)) {
            $registrationIds = collect($this->registrations)->pluck('id');
            $childIds = collect($this->children)->pluck('id');
            $guardianIds = collect($this->guardians)->pluck('id');
            $deliveryIds = DB::table('deliveries')->whereIn('campaign_registration_id', $registrationIds)->pluck('id');

            DB::table('delivery_evidence')->whereIn('delivery_id', $deliveryIds)->delete();
            DB::table('delivery_receipts')->whereIn('delivery_id', $deliveryIds)->delete();
            DB::table('delivery_items')->whereIn('delivery_id', $deliveryIds)->delete();
            DB::table('inventory_movements')->where('inventory_balance_id', $this->balance->id)->delete();
            DB::table('deliveries')->whereIn('id', $deliveryIds)->delete();
            DB::table('delivery_authorizations')->whereIn('campaign_registration_id', $registrationIds)->delete();
            DB::table('toy_assignments')->whereIn('campaign_registration_id', $registrationIds)->delete();
            if ($this->purchase) {
                DB::table('purchase_receipt_items')->where('purchase_id', $this->purchase->id)->delete();
                DB::table('purchase_receipts')->where('purchase_id', $this->purchase->id)->delete();
                DB::table('purchase_items')->where('purchase_id', $this->purchase->id)->delete();
                DB::table('purchases')->where('id', $this->purchase->id)->delete();
            }
            if ($this->supplier) {
                DB::table('suppliers')->where('id', $this->supplier->id)->delete();
            }
            DB::table('inventory_balances')->where('id', $this->balance->id)->delete();
            DB::table('campaign_registrations')->whereIn('id', $registrationIds)->delete();
            DB::table('child_guardians')->whereIn('child_id', $childIds)->orWhereIn('guardian_id', $guardianIds)->delete();
            DB::table('children')->whereIn('id', $childIds)->delete();
            DB::table('guardians')->whereIn('id', $guardianIds)->delete();
            DB::table('toys')->where('id', $this->toy->id)->delete();
            DB::table('toy_categories')->where('id', $this->category->id)->delete();
            // Estas pruebas confirman datos reales; la limpieza de auditoría usa el modo de mantenimiento explícito.
            DB::statement("select set_config('nsm.audit_maintenance', 'on', false)");
            if ($this->deliveryOperators !== []) {
                DB::table('activity_logs')->whereIn('actor_user_id', $this->deliveryOperators)->delete();
                User::query()->whereKey($this->deliveryOperators)->update(['delivery_point_id' => null]);
                User::query()->whereKey($this->deliveryOperators)->delete();
            }
            DB::table('delivery_points')->where('id', $this->point->id)->delete();
            DB::table('sectors')->where('id', $this->sector->id)->delete();
            DB::table('campaigns')->where('id', $this->campaign->id)->delete();
            DB::table('activity_logs')->where('actor_user_id', $this->actor->id)->delete();
            DB::statement("select set_config('nsm.audit_maintenance', '', false)");
            $this->actor->delete();
        }

        parent::tearDown();
    }

    public function test_concurrent_registrations_for_one_child_generate_one_registration(): void
    {
        $child = Child::query()->create([
            'first_name' => 'Concurrency', 'last_name' => 'Registration', 'birth_date' => '2020-01-01',
            'status' => 'active', 'created_by' => $this->actor->id,
        ]);
        $this->children[] = $child;
        $this->point->schedules()->create([
            'campaign_id' => $this->campaign->id, 'delivery_date' => '2026-11-24', 'starts_at' => '09:00', 'ends_at' => '11:00',
        ]);
        try {
            [$results] = $this->runPair('register', [$child->id, $child->id], [(string) $this->campaign->id, (string) $this->point->id]);
            $this->assertCount(1, array_filter($results, fn (string $result) => str_starts_with($result, 'registered:')));
            $this->assertCount(1, array_filter($results, fn (string $result) => $result === 'rejected'));
            $this->assertSame(1, CampaignRegistration::query()->where('child_id', $child->id)->count());
        } finally {
            $this->registrations = CampaignRegistration::query()->where('child_id', $child->id)->get()->all();
            $this->point->schedules()->delete();
        }
    }

    public function test_simultaneous_reservations_cannot_overbook_one_remaining_unit(): void
    {
        $first = $this->registration(1);
        $second = $this->registration(2);
        [$results, $processes] = $this->runPair('reserve', [$first->id, $second->id]);

        $this->assertCount(2, $processes);
        $this->assertSame(1, collect($results)->filter(fn (string $result): bool => str_starts_with($result, 'reserved:'))->count());
        $this->assertSame(1, collect($results)->filter(fn (string $result): bool => $result === 'rejected')->count());
        $this->assertSame(1, (int) $this->balance->fresh()->on_hand_quantity);
        $this->assertSame(1, (int) $this->balance->fresh()->reserved_quantity);
        $this->assertSame(1, DB::table('toy_assignments')->whereIn('campaign_registration_id', [$first->id, $second->id])->count());
    }

    public function test_concurrent_duplicate_assignment_keeps_one_reservation_even_when_stock_remains(): void
    {
        $registration = $this->registration(1);
        $this->balance->update(['on_hand_quantity' => 2]);
        [$results, $processes] = $this->runPair('reserve', [$registration->id, $registration->id]);

        $this->assertCount(2, $processes);
        $this->assertSame(1, collect($results)->filter(fn (string $result): bool => str_starts_with($result, 'reserved:'))->count());
        $this->assertSame(1, collect($results)->filter(fn (string $result): bool => $result === 'rejected')->count());
        $this->assertSame(1, $this->balance->refresh()->reserved_quantity);
        $this->assertSame(1, $registration->assignments()->count());
    }

    public function test_concurrent_manual_exits_cannot_debit_the_same_unit_twice(): void
    {
        [$results, $processes] = $this->runPair('adjust', [$this->balance->id, $this->balance->id]);

        $this->assertCount(2, $processes);
        $this->assertSame(1, collect($results)->filter(fn (string $result): bool => str_starts_with($result, 'adjusted:'))->count());
        $this->assertSame(1, collect($results)->filter(fn (string $result): bool => $result === 'rejected')->count());
        $this->assertSame(0, $this->balance->refresh()->available_quantity);
        $this->assertSame(1, $this->balance->movements()->where('movement_type', 'ajuste')->count());
    }

    public function test_manual_exit_and_reservation_cannot_claim_the_same_unit(): void
    {
        $registration = $this->registration(1);
        [$results] = $this->runWorkers([
            ['adjust', $this->balance->id, null],
            ['reserve', $registration->id, null],
        ]);

        $this->assertSame(1, collect($results)->filter(fn (string $result): bool => $result === 'rejected')->count());
        $this->assertSame(0, $this->balance->refresh()->available_quantity);
        $this->assertSame(1, $this->balance->movements()->count());
    }

    public function test_simultaneous_cancellations_release_a_reservation_only_once(): void
    {
        $registration = $this->registration(1);
        $assignment = app(InventoryService::class)->reserve($this->actor, $registration, $this->toy, 1);
        [$results, $processes] = $this->runPair('cancel', [$assignment->id, $assignment->id]);

        $this->assertCount(2, $processes);
        $this->assertSame(1, collect($results)->filter(fn (string $result): bool => str_starts_with($result, 'cancelled:'))->count());
        $this->assertSame(1, collect($results)->filter(fn (string $result): bool => $result === 'rejected')->count());
        $this->assertSame(1, (int) $this->balance->fresh()->on_hand_quantity);
        $this->assertSame(0, (int) $this->balance->fresh()->reserved_quantity);
        $this->assertSame(1, DB::table('inventory_movements')->where('toy_assignment_id', $assignment->id)->where('movement_type', 'liberacion_reserva')->count());
    }

    public function test_simultaneous_code_issuance_leaves_only_one_active_code(): void
    {
        $registration = $this->registration(1, true);
        [$results, $processes] = $this->runPair('issue', [$registration->id, $registration->id]);

        $this->assertCount(2, $processes);
        $this->assertCount(2, array_filter($results, fn (string $result): bool => str_starts_with($result, 'issued:')));
        $this->assertSame(1, DB::table('delivery_authorizations')->where('campaign_registration_id', $registration->id)->whereNull('revoked_at')->whereNull('consumed_at')->whereNotNull('code_hmac')->count());
        $this->assertSame(1, DB::table('delivery_authorizations')->where('campaign_registration_id', $registration->id)->whereNotNull('revoked_at')->count());
        $this->assertSame(2, DB::table('activity_logs')->where('actor_user_id', $this->actor->id)->where('event', 'delivery.authorization_issued')->count());
    }

    public function test_simultaneous_consumption_of_one_code_creates_only_one_delivery(): void
    {
        $registration = $this->registration(1, true);
        app(InventoryService::class)->reserve($this->actor, $registration, $this->toy, 1);
        $guardian = $this->guardians[0];
        $rut = $this->guardianRuts[0];
        $issued = app(DeliveryAuthorizationService::class)->issueCode($this->actor, $registration, $guardian, 'Concurrent recipient', $rut);
        [$results, $processes] = $this->runPair('consume', [$issued['authorization']->id, $issued['authorization']->id], [$issued['code'], $rut]);

        $this->assertCount(2, $processes);
        $this->assertSame(1, collect($results)->filter(fn (string $result): bool => str_starts_with($result, 'consumed:'))->count());
        $this->assertSame(1, collect($results)->filter(fn (string $result): bool => $result === 'rejected')->count());
        $this->assertNotNull($issued['authorization']->fresh()->consumed_at);
        $this->assertNull($issued['authorization']->fresh()->code_hmac);
        $this->assertSame(1, DB::table('deliveries')->where('campaign_registration_id', $registration->id)->count());
        $this->assertSame(1, DB::table('activity_logs')->where('event', 'delivery.created')->where('actor_user_id', $this->actor->id)->count());
    }

    public function test_qr_and_manual_candidates_compete_for_a_single_guardian_delivery(): void
    {
        $registration = $this->registration(1, true);
        $registration->update(['validation_status' => 'validated']);
        app(InventoryService::class)->reserve($this->actor, $registration, $this->toy, 1);
        $first = User::factory()->create(['delivery_point_id' => $this->point->id]);
        $second = User::factory()->create(['delivery_point_id' => $this->point->id]);
        $this->deliveryOperators = [$first->id, $second->id];
        $first->assignRole(RoleNames::DELIVERER);
        $second->assignRole(RoleNames::DELIVERER);
        $rut = $this->guardianRuts[0];

        [$results] = $this->runWorkers([
            ['guardian-delivery', $registration->id, [$first->id.':qr', $rut]],
            ['guardian-delivery', $registration->id, [$second->id.':manual', $rut]],
        ]);

        $this->assertSame(1, collect($results)->filter(fn (string $result): bool => str_starts_with($result, 'delivered:'))->count());
        $this->assertSame(1, collect($results)->filter(fn (string $result): bool => $result === 'rejected')->count());
        $this->assertSame(1, $registration->deliveries()->count());
        $this->assertSame(0, $this->balance->fresh()->on_hand_quantity);
        $this->assertSame(0, $this->balance->fresh()->reserved_quantity);
    }

    public function test_report_snapshot_keeps_the_same_data_during_a_committed_write(): void
    {
        $name = $this->campaign->name;
        config(['database.connections.parallel_report' => config('database.connections.pgsql')]);
        $other = DB::connection('parallel_report');
        try {
            app(MunicipalWorkbook::class)->snapshot(function () use ($name, $other): void {
                $query = DB::table('campaigns')->where('id', $this->campaign->id);
                $this->assertSame($name, $query->value('name'));
                $other->table('campaigns')->where('id', $this->campaign->id)->update(['name' => $name.' updated']);
                $this->assertSame($name, $query->value('name'));
            });
            $this->assertSame($name.' updated', $this->campaign->fresh()->name);
        } finally {
            DB::purge('parallel_report');
        }
    }

    public function test_simultaneous_partial_receipts_never_exceed_ordered_quantity(): void
    {
        $this->purchase = Purchase::query()->create([
            'campaign_id' => $this->campaign->id, 'supplier_id' => $this->supplier->id, 'created_by' => $this->actor->id,
            'status' => 'ordenada', 'ordered_on' => '2026-01-01',
        ]);
        $this->purchaseItem = PurchaseItem::query()->create([
            'purchase_id' => $this->purchase->id, 'toy_id' => $this->toy->id, 'ordered_quantity' => 5,
            'received_quantity' => 0, 'unit_net_price_clp' => 1000, 'vat_rate_basis_points' => 1900,
            'unit_vat_clp' => 190, 'unit_total_clp' => 1190,
        ]);
        $receiptItems = [];
        foreach ([4, 4] as $index => $quantity) {
            $receipt = PurchaseReceipt::query()->create([
                'purchase_id' => $this->purchase->id, 'delivery_point_id' => $this->point->id,
                'received_by' => $this->actor->id, 'received_at' => now(), 'document_reference' => 'CON-'.$this->token().$index,
            ]);
            $receiptItems[] = PurchaseReceiptItem::query()->create([
                'purchase_receipt_id' => $receipt->id, 'purchase_item_id' => $this->purchaseItem->id,
                'purchase_id' => $this->purchase->id, 'quantity' => $quantity,
            ]);
        }

        [$results, $processes] = $this->runPair('receive', [$receiptItems[0]->id, $receiptItems[1]->id]);
        $this->assertCount(2, $processes);
        $this->assertSame(1, collect($results)->filter(fn (string $result): bool => str_starts_with($result, 'received:'))->count());
        $this->assertSame(1, collect($results)->filter(fn (string $result): bool => $result === 'rejected')->count());
        $this->assertSame(4, (int) $this->purchaseItem->fresh()->received_quantity);
        $this->assertSame(5, (int) $this->balance->fresh()->on_hand_quantity);
        $this->assertSame(1, DB::table('inventory_movements')->whereIn('purchase_receipt_item_id', [$receiptItems[0]->id, $receiptItems[1]->id])->count());
    }

    public function test_concurrent_requests_with_the_same_receipt_reference_only_post_once(): void
    {
        $this->purchase = Purchase::query()->create([
            'campaign_id' => $this->campaign->id, 'supplier_id' => $this->supplier->id,
            'created_by' => $this->actor->id, 'status' => 'ordenada',
        ]);
        $this->purchaseItem = $this->purchase->items()->create([
            'toy_id' => $this->toy->id, 'ordered_quantity' => 5,
            'unit_net_price_clp' => 1000, 'vat_rate_basis_points' => 1900,
            'unit_vat_clp' => 190, 'unit_total_clp' => 1190,
        ]);
        [$results, $processes] = $this->runWorkers([
            ['register-receipt', $this->purchaseItem->id, ['GUIA-C3']],
            ['register-receipt', $this->purchaseItem->id, ['guia-c3']],
        ]);

        $this->assertCount(2, $processes);
        $this->assertSame(1, collect($results)->filter(fn (string $result): bool => str_starts_with($result, 'received:'))->count());
        $this->assertSame(1, collect($results)->filter(fn (string $result): bool => $result === 'rejected')->count());
        $this->assertSame(1, $this->purchase->receipts()->count());
        $this->assertSame(2, $this->purchaseItem->refresh()->received_quantity);
        $this->assertSame(3, $this->balance->refresh()->on_hand_quantity);
        $this->assertSame(1, $this->balance->movements()->where('movement_type', 'recepcion')->count());
    }

    public function test_code_reissue_racing_consumption_has_one_serialized_outcome(): void
    {
        $registration = $this->registration(1, true);
        app(InventoryService::class)->reserve($this->actor, $registration, $this->toy, 1);
        $rut = $this->guardianRuts[0];
        $guardian = $this->guardians[0];
        $original = app(DeliveryAuthorizationService::class)->issueCode($this->actor, $registration, $guardian, 'Concurrent recipient', $rut);
        [$results, $processes] = $this->runWorkers([
            ['issue', $registration->id, null],
            ['consume', $original['authorization']->id, [$original['code'], $rut]],
        ]);

        $this->assertCount(2, $results);
        $this->assertCount(2, $processes);
        $this->assertSame(1, collect($results)->filter(fn (string $result): bool => str_starts_with($result, 'issued:'))->count()
            + collect($results)->filter(fn (string $result): bool => str_starts_with($result, 'consumed:'))->count());
        $this->assertSame(1, DB::table('deliveries')->where('campaign_registration_id', $registration->id)->count()
            + DB::table('delivery_authorizations')->where('campaign_registration_id', $registration->id)->whereNull('revoked_at')->whereNull('consumed_at')->whereNotNull('code_hmac')->count());
        $this->assertSame(1, DB::table('activity_logs')->where('actor_user_id', $this->actor->id)->where('event', 'delivery.authorization_issued')->count() - 1
            + DB::table('activity_logs')->where('actor_user_id', $this->actor->id)->where('event', 'delivery.created')->count());
    }

    public function test_duplicate_and_over_order_receipts_do_not_increase_inventory(): void
    {
        $this->purchase = Purchase::query()->create([
            'campaign_id' => $this->campaign->id, 'supplier_id' => $this->supplier->id, 'created_by' => $this->actor->id,
            'status' => 'ordenada', 'ordered_on' => '2026-01-01',
        ]);
        $this->purchaseItem = PurchaseItem::query()->create([
            'purchase_id' => $this->purchase->id, 'toy_id' => $this->toy->id, 'ordered_quantity' => 3,
            'received_quantity' => 0, 'unit_net_price_clp' => 1000, 'vat_rate_basis_points' => 1900,
            'unit_vat_clp' => 190, 'unit_total_clp' => 1190,
        ]);
        $receipt = PurchaseReceipt::query()->create([
            'purchase_id' => $this->purchase->id, 'delivery_point_id' => $this->point->id,
            'received_by' => $this->actor->id, 'received_at' => now(), 'document_reference' => 'DUP-'.$this->token(),
        ]);
        $valid = PurchaseReceiptItem::query()->create([
            'purchase_receipt_id' => $receipt->id, 'purchase_item_id' => $this->purchaseItem->id,
            'purchase_id' => $this->purchase->id, 'quantity' => 2,
        ]);
        $service = app(PurchaseReceivingService::class);
        $service->post($this->actor, $valid);

        try {
            $service->post($this->actor, $valid->fresh());
            $this->fail('La recepción repetida debe rechazarse.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('receipt', $exception->errors());
        }

        $overReceipt = PurchaseReceipt::query()->create([
            'purchase_id' => $this->purchase->id, 'delivery_point_id' => $this->point->id,
            'received_by' => $this->actor->id, 'received_at' => now(), 'document_reference' => 'OVER-'.$this->token(),
        ]);
        $excess = PurchaseReceiptItem::query()->create([
            'purchase_receipt_id' => $overReceipt->id, 'purchase_item_id' => $this->purchaseItem->id,
            'purchase_id' => $this->purchase->id, 'quantity' => 2,
        ]);

        try {
            $service->post($this->actor, $excess);
            $this->fail('Una recepción superior al saldo ordenado debe rechazarse.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }

        $this->assertSame(2, (int) $this->purchaseItem->fresh()->received_quantity);
        $this->assertSame(3, (int) $this->balance->fresh()->on_hand_quantity);
        $this->assertSame(1, DB::table('inventory_movements')->where('purchase_receipt_item_id', $valid->id)->count());
    }

    private function registration(int $sequence, bool $linkGuardian = false): CampaignRegistration
    {
        $child = Child::query()->create([
            'first_name' => 'Concurrent '.$sequence, 'last_name' => 'Test', 'birth_date' => '2020-01-01',
            'status' => 'active', 'duplicate_review_status' => 'no_aplica', 'created_by' => $this->actor->id,
        ]);
        $this->children[] = $child;
        $registration = CampaignRegistration::query()->create([
            'campaign_id' => $this->campaign->id, 'child_id' => $child->id, 'delivery_point_id' => $this->point->id,
            'sequence_number' => $sequence, 'code' => 'NAV-'.$this->campaign->year.'-'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT),
            'status' => 'registrado', 'registered_at' => now(), 'created_by' => $this->actor->id,
        ]);
        $this->registrations[] = $registration;

        if ($linkGuardian) {
            $rut = $this->validRut();
            $guardian = app(GuardianRegistrationService::class)->create($this->actor, [
                'first_name' => 'Concurrent guardian', 'last_name' => 'Test', 'rut' => $rut,
            ]);
            $this->guardians[] = $guardian;
            $this->guardianRuts[] = $rut;
            app(ChildGuardianService::class)->link($this->actor, $child, $guardian, [
                'relationship' => 'tutor', 'authorized_to_collect' => true,
            ]);
        }

        return $registration;
    }

    /** @return array{list<string>, list<resource>} */
    private function runPair(string $mode, array $targetIds, ?array $extra = null): array
    {
        return $this->runWorkers(array_map(fn (int $id): array => [$mode, $id, $extra], $targetIds));
    }

    private function runWorkers(array $specifications): array
    {
        $barrier = sys_get_temp_dir().DIRECTORY_SEPARATOR.'navidad-concurrency-'.bin2hex(random_bytes(8)).'.ready';
        $worker = __DIR__.'/../Support/postgres_concurrency_worker.php';
        $processes = [];
        $markers = [];
        foreach ($specifications as [$mode, $targetId, $extra]) {
            $pipes = [];
            $command = [PHP_BINARY, $worker, $mode, (string) $this->actor->id, (string) $targetId, $barrier];
            if (is_array($extra)) {
                array_push($command, ...$extra);
            }
            $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
            $this->assertIsResource($process);
            $markers[] = $barrier.'.'.proc_get_status($process)['pid'];
            fclose($pipes[0]);
            $processes[] = [$process, $pipes];
        }

        $deadline = microtime(true) + 10;
        while (count(array_filter($markers, 'is_file')) < count($markers) && microtime(true) < $deadline) {
            usleep(10000);
        }
        $ready = count(array_filter($markers, 'is_file'));
        touch($barrier);
        $results = [];
        foreach ($processes as [$process, $pipes]) {
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exitCode = proc_close($process);
            $this->assertSame(0, $exitCode, trim($stderr));
            $results[] = trim($stdout);
        }
        unlink($barrier);
        foreach ($markers as $marker) {
            if (is_file($marker)) {
                unlink($marker);
            }
        }
        $this->assertSame(count($processes), $ready, 'Todos los procesos deben estar conectados antes de iniciar la carrera.');

        return [$results, $processes];
    }

    private function token(): string
    {
        return strtoupper(bin2hex(random_bytes(4)));
    }

    private function validRut(): string
    {
        $number = (string) random_int(10_000_000, 99_999_999);
        $sum = 0;
        $factor = 2;
        foreach (array_reverse(str_split($number)) as $digit) {
            $sum += (int) $digit * $factor;
            $factor = $factor === 7 ? 2 : $factor + 1;
        }
        $check = 11 - ($sum % 11);
        $verifier = match ($check) {
            11 => '0',
            10 => 'K',
            default => (string) $check,
        };

        return $number.'-'.$verifier;
    }
}

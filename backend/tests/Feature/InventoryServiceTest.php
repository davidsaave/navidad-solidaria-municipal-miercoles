<?php

namespace Tests\Feature;

use App\Enums\CampaignStatus;
use App\Enums\PurchaseStatus;
use App\Enums\RegistrationStatus;
use App\Models\Campaign;
use App\Models\CampaignRegistration;
use App\Models\Child;
use App\Models\DeliveryPoint;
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
use App\Services\InventoryService;
use App\Services\PurchaseReceivingService;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InventoryServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_refresh_database_uses_the_isolated_test_connection(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertFalse(app()->configurationIsCached());

        if (config('database.default') === 'sqlite') {
            $this->assertSame(':memory:', config('database.connections.sqlite.database'));
            $this->assertSame('', config('database.connections.sqlite.url'));
            $this->assertSame('sqlite', DB::connection()->getDriverName());

            return;
        }

        $this->assertSame('pgsql', config('database.default'));
        $this->assertSame('127.0.0.1', config('database.connections.pgsql.host'));
        [$database, $username, $port] = match (config('database.connections.pgsql.database')) {
            'e1_disposable' => ['e1_disposable', 'e1_test', '56549'],
            'navidad_solidaria_disposable_test' => ['navidad_solidaria_disposable_test', 'navidad_solidaria_test', '55432'],
            default => ['navidad_solidaria_test', 'navidad_solidaria_test', '5432'],
        };
        $this->assertSame($port, (string) config('database.connections.pgsql.port'));
        $this->assertSame($database, config('database.connections.pgsql.database'));
        $this->assertSame($username, config('database.connections.pgsql.username'));
        $this->assertEmpty(config('database.connections.pgsql.url'));
        $this->assertSame('disable', config('database.connections.pgsql.sslmode'));
        $this->assertSame('pgsql', DB::connection()->getDriverName());
    }

    public function test_reservation_and_cancellation_keep_physical_stock_and_release_reserved_stock(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $actor = User::factory()->create();
        $actor->assignRole(RoleNames::ADMINISTRATOR);
        $sector = Sector::query()->create(['code' => 'SEC-1', 'name' => 'Sector 1']);
        $point = DeliveryPoint::query()->create(['sector_id' => $sector->id, 'code' => 'POINT-1', 'name' => 'Punto 1']);
        $campaign = Campaign::query()->create(['name' => 'Campaña', 'year' => 2026, 'status' => CampaignStatus::Open, 'starts_on' => '2026-12-01']);
        $child = Child::query()->create(['first_name' => 'Ana', 'last_name' => 'Pérez', 'birth_date' => '2020-01-01', 'status' => 'active', 'duplicate_review_status' => 'no_aplica']);
        $registration = CampaignRegistration::query()->create([
            'campaign_id' => $campaign->id, 'child_id' => $child->id, 'delivery_point_id' => $point->id,
            'sequence_number' => 1, 'code' => 'NAV-2026-000001', 'status' => RegistrationStatus::Registered,
            'registered_at' => now(), 'created_by' => $actor->id,
        ]);
        $category = ToyCategory::query()->create(['name' => 'Didácticos']);
        $toy = Toy::query()->create(['toy_category_id' => $category->id, 'sku' => 'TOY-1', 'name' => 'Bloques']);
        $balance = InventoryBalance::query()->create(['toy_id' => $toy->id, 'delivery_point_id' => $point->id, 'on_hand_quantity' => 2, 'reserved_quantity' => 0]);

        $service = app(InventoryService::class);
        $assignment = $service->reserve($actor, $registration, $toy, 2);
        $this->assertSame(2, $balance->fresh()->on_hand_quantity);
        $this->assertSame(2, $balance->fresh()->reserved_quantity);
        $this->assertSame(RegistrationStatus::ToyAssigned, $registration->fresh()->status);

        try {
            $service->reserve($actor, $registration, $toy, 1);
            $this->fail('No debe permitirse reservar más que el stock disponible.');
        } catch (ValidationException) {
            $this->assertSame(2, $balance->fresh()->reserved_quantity);
        }

        $service->cancelReservation($actor, $assignment, 'Corrección de asignación');
        $this->assertSame(2, $balance->fresh()->on_hand_quantity);
        $this->assertSame(0, $balance->fresh()->reserved_quantity);
        $this->assertSame(RegistrationStatus::Registered, $registration->fresh()->status);
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_inventory_increases_only_when_a_partial_purchase_receipt_is_posted(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $actor = User::factory()->create();
        $actor->assignRole(RoleNames::ADMINISTRATOR);
        $sector = Sector::query()->create(['code' => 'SEC-2', 'name' => 'Sector 2']);
        $point = DeliveryPoint::query()->create(['sector_id' => $sector->id, 'code' => 'POINT-2', 'name' => 'Punto 2']);
        $campaign = Campaign::query()->create(['name' => 'Campaña', 'year' => 2027, 'status' => CampaignStatus::Open]);
        $category = ToyCategory::query()->create(['name' => 'Juegos']);
        $toy = Toy::query()->create(['toy_category_id' => $category->id, 'sku' => 'TOY-2', 'name' => 'Pelota']);
        $supplier = Supplier::query()->create(['legal_name' => 'Proveedor', 'is_active' => true]);
        $purchase = Purchase::query()->create(['campaign_id' => $campaign->id, 'supplier_id' => $supplier->id, 'created_by' => $actor->id, 'status' => PurchaseStatus::Ordered]);
        $item = PurchaseItem::query()->create([
            'purchase_id' => $purchase->id, 'toy_id' => $toy->id, 'ordered_quantity' => 10, 'received_quantity' => 0,
            'unit_net_price_clp' => 1000, 'vat_rate_basis_points' => 1900, 'unit_vat_clp' => 190, 'unit_total_clp' => 1190,
        ]);
        $receipt = PurchaseReceipt::query()->create(['purchase_id' => $purchase->id, 'delivery_point_id' => $point->id, 'received_by' => $actor->id, 'received_at' => now()]);
        $receiptItem = PurchaseReceiptItem::query()->create(['purchase_receipt_id' => $receipt->id, 'purchase_item_id' => $item->id, 'purchase_id' => $purchase->id, 'quantity' => 4]);

        $this->assertDatabaseCount('inventory_balances', 0);
        app(PurchaseReceivingService::class)->post($actor, $receiptItem);

        $this->assertDatabaseHas('inventory_balances', ['toy_id' => $toy->id, 'delivery_point_id' => $point->id, 'on_hand_quantity' => 4, 'reserved_quantity' => 0]);
        $this->assertSame(4, $item->fresh()->received_quantity);
        $this->assertSame(PurchaseStatus::PartialReceipt, $purchase->fresh()->status);
        $this->assertNotNull($receiptItem->fresh()->posted_at);
    }
}

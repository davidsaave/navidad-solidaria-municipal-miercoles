<?php

namespace Tests\Feature;

use App\Enums\PurchaseStatus;
use App\Models\Campaign;
use App\Models\DeliveryPoint;
use App\Models\Purchase;
use App\Models\Sector;
use App\Models\Supplier;
use App\Models\Toy;
use App\Models\ToyCategory;
use App\Models\User;
use App\Services\PurchaseManagementService;
use App\Services\PurchasePricingService;
use App\Services\RutProtectionService;
use App\Services\SupplierRegistrationService;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class PurchaseApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_historical_supplier_data_remains_protected_and_inaccessible_by_http(): void
    {
        $actor = $this->login(RoleNames::ADMINISTRATOR);
        $rut = '12.345.678-5';
        $service = app(SupplierRegistrationService::class);
        $supplier = $service->create($actor, ['legal_name' => 'Proveedor histórico', 'rut' => $rut, 'contact_email' => 'proveedor@example.test']);
        $protection = app(RutProtectionService::class);
        $this->assertSame('123456785', $protection->decrypt($supplier->rut_ciphertext));
        $this->assertSame($protection->lookupHash($rut), $supplier->rut_hmac);
        $this->assertNotSame('proveedor@example.test', $supplier->contact_email_ciphertext);
        $this->assertArrayNotHasKey('rut_ciphertext', $supplier->toArray());
        $this->getJson('/api/suppliers/'.$supplier->id)->assertNotFound();
        $this->patchJson('/api/suppliers/'.$supplier->id, ['rut' => null])->assertNotFound();
        $this->deleteJson('/api/suppliers/'.$supplier->id)->assertNotFound();
        $this->assertSame($supplier->rut_hmac, $supplier->fresh()->rut_hmac);
    }

    public function test_historical_purchase_total_remains_exact_and_ordered_purchase_is_not_editable(): void
    {
        $actor = $this->login(RoleNames::ADMINISTRATOR);
        $payload = $this->payload($this->fixture($actor));
        $service = app(PurchaseManagementService::class);
        $purchase = $service->save($actor, null, $payload);
        $this->assertSame($actor->id, $purchase->created_by);
        $this->assertSame(PurchaseStatus::Draft, $purchase->status);
        $this->assertSame('2383', app(PurchasePricingService::class)->quote($payload['items'])['total_clp']);
        $ordered = $service->transition($actor, $purchase, PurchaseStatus::Ordered);
        $this->patchJson('/api/purchases/'.$ordered->id, ['notes' => 'Cambio'])->assertNotFound();
        $this->expectException(ConflictHttpException::class);
        $service->save($actor, $ordered, ['notes' => 'Cambio']);
    }

    public function test_historical_unit_rounding_remains_exact_and_quote_endpoint_is_retired(): void
    {
        $this->login(RoleNames::ADMINISTRATOR);
        $items = [
            ['price_basis' => 'gross', 'unit_price_clp' => 16, 'ordered_quantity' => 3],
        ];
        $pricing = app(PurchasePricingService::class);
        $this->assertSame([
            'subtotal_clp' => '39', 'vat_clp' => '9', 'total_clp' => '48',
        ], $pricing->quote($items));
        $this->assertSame('2299954985937000000000000', $pricing->quote([
            ['price_basis' => 'gross', 'unit_price_clp' => 1071000000000000, 'ordered_quantity' => 2147483647],
        ])['total_clp']);
        $this->postJson('/api/purchases/quote', ['items' => $items])->assertNotFound();
        $this->assertDatabaseCount('purchases', 0);
    }

    public function test_database_enforces_gross_split_and_keeps_legacy_net_default(): void
    {
        $actor = $this->login(RoleNames::COORDINATOR);
        $fixture = $this->fixture($actor);
        $purchase = Purchase::query()->create([
            'campaign_id' => $fixture['campaign'], 'supplier_id' => $fixture['supplier'], 'created_by' => $actor->id,
        ]);
        $legacy = $purchase->items()->create([
            'toy_id' => $fixture['toys'][0], 'ordered_quantity' => 2,
            'unit_net_price_clp' => 50, 'unit_vat_clp' => 10, 'unit_total_clp' => 60,
        ])->refresh();
        $this->assertSame('net', $legacy->price_basis);
        $this->assertSame(120, (int) $legacy->unit_total_clp * (int) $legacy->ordered_quantity);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('purchase_item_vat_check');
        DB::transaction(fn () => $purchase->items()->create([
            'toy_id' => $fixture['toys'][1], 'ordered_quantity' => 1, 'price_basis' => 'gross',
            'unit_net_price_clp' => 2, 'unit_vat_clp' => 1, 'unit_total_clp' => 3,
        ]));
    }

    public function test_historical_receipt_preserves_the_stock_it_posted_and_cannot_be_changed_by_http(): void
    {
        $actor = $this->login(RoleNames::ADMINISTRATOR);
        $fixture = $this->fixture($actor);
        $service = app(PurchaseManagementService::class);
        $purchase = $service->save($actor, null, $this->payload($fixture));
        $purchase = $service->transition($actor, $purchase, PurchaseStatus::Ordered);
        $line = $purchase->items()->where('toy_id', $fixture['toys'][0])->sole();
        $data = ['delivery_point_id' => $fixture['point'], 'document_reference' => 'GUIA-C3-1',
            'items' => [['purchase_item_id' => $line->id, 'quantity' => 1]]];
        $receipt = $service->receive($actor, $purchase, $data);

        $this->postJson("/api/purchases/{$purchase->id}/receipts", $data)->assertNotFound();
        $this->getJson("/api/purchases/{$purchase->id}/receipts/{$receipt->id}")->assertNotFound();
        $this->assertSame(1, $purchase->receipts()->count());
        $this->assertSame(1, $line->fresh()->received_quantity);
        $this->assertSame($actor->id, $receipt->received_by);
        $this->assertDatabaseHas('inventory_balances', [
            'toy_id' => $fixture['toys'][0], 'delivery_point_id' => $fixture['point'], 'on_hand_quantity' => 1, 'reserved_quantity' => 0,
        ]);
        $this->assertDatabaseHas('activity_logs', ['event' => 'purchase.receipt_posted', 'actor_user_id' => $actor->id]);
    }

    #[DataProvider('deniedRoles')]
    public function test_retired_purchase_endpoints_deny_all_roles(?string $role): void
    {
        $actor = User::factory()->create();
        $fixture = $this->fixture($actor);
        $purchase = Purchase::query()->create([
            'campaign_id' => $fixture['campaign'], 'supplier_id' => $fixture['supplier'], 'created_by' => $actor->id,
        ]);
        if ($role !== null) {
            $this->login($role);
        }
        foreach ([
            ['GET', '/api/suppliers'], ['POST', '/api/suppliers'], ['GET', '/api/purchases'],
            ['POST', '/api/purchases'], ['POST', '/api/purchases/quote'], ['POST', '/api/purchases/'.$purchase->id.'/receipts'],
            ['GET', '/api/campaigns/'.$fixture['campaign'].'/purchase-costs'],
        ] as [$method, $path]) {
            $this->json($method, $path)->assertNotFound();
        }
    }

    public static function deniedRoles(): array
    {
        return [[null], [RoleNames::MANAGER], [RoleNames::DELIVERER], [RoleNames::ADMINISTRATOR]];
    }

    private function fixture(User $actor): array
    {
        $campaign = Campaign::query()->create(['name' => 'Campaña C3', 'year' => 2033, 'created_by' => $actor->id]);
        $sector = Sector::query()->create(['code' => 'C3', 'name' => 'Sector C3']);
        $point = DeliveryPoint::query()->create(['sector_id' => $sector->id, 'code' => 'C3', 'name' => 'Punto C3']);
        $supplier = Supplier::query()->create(['legal_name' => 'Proveedor C3']);
        $category = ToyCategory::query()->create(['name' => 'Categoría C3']);
        $toys = [];
        foreach (['A', 'B'] as $code) {
            $toys[] = Toy::query()->create(['toy_category_id' => $category->id, 'sku' => 'C3-'.$code, 'name' => 'Juguete '.$code])->id;
        }

        return ['campaign' => $campaign->id, 'supplier' => $supplier->id, 'point' => $point->id, 'toys' => $toys];
    }

    private function payload(array $fixture): array
    {
        return ['campaign_id' => $fixture['campaign'], 'supplier_id' => $fixture['supplier'], 'document_reference' => 'OC-C3',
            'items' => [
                ['toy_id' => $fixture['toys'][0], 'ordered_quantity' => 2, 'unit_price_clp' => 1000, 'price_basis' => 'net', 'received_quantity' => 2, 'vat_rate_basis_points' => 0],
                ['toy_id' => $fixture['toys'][1], 'ordered_quantity' => 1, 'unit_price_clp' => 3, 'price_basis' => 'gross'],
            ],
        ];
    }

    private function login(string $role): User
    {
        $password = Str::random(32);
        $user = User::factory()->create(['password' => $password]);
        $user->assignRole($role);
        $login = $this->postJson('/api/login', ['email' => $user->email, 'password' => $password])->assertOk();
        $cookie = $login->getCookie(config('session.cookie'), false);
        $this->assertNotNull($cookie);
        $this->withCookie($cookie->getName(), $cookie->getValue());

        return $user;
    }
}

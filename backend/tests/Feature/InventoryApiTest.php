<?php

namespace Tests\Feature;

use App\Models\DeliveryPoint;
use App\Models\InventoryBalance;
use App\Models\InventoryMovement;
use App\Models\Sector;
use App\Models\Toy;
use App\Models\ToyCategory;
use App\Models\User;
use App\Services\InventoryService;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InventoryApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_central_stock_receipt_distribution_and_retired_catalog_routes(): void
    {
        $actor = $this->authenticate(RoleNames::ADMINISTRATOR);
        [$historicalToy, $point] = $this->pair();
        $payload = ['sku' => 'API-E1', 'name' => 'Rompecabezas', 'quantity' => 5];

        $this->postJson('/api/toys', array_replace($payload, ['quantity' => -1]))->assertUnprocessable();
        $toy = $this->postJson('/api/toys', $payload)->assertCreated()->json('data.id');
        $this->assertDatabaseHas('toys', ['id' => $toy, 'toy_category_id' => null]);
        $this->postJson('/api/toys', array_replace($payload, ['name' => 'Otro nombre']))
            ->assertConflict()->assertJsonPath('data.id', $toy)->assertJsonPath('data.name', $payload['name']);
        $this->postJson("/api/toys/$toy/replenishments", ['quantity' => 2])->assertNoContent();
        $distribution = ['delivery_point_id' => $point->id, 'quantity' => 3];
        $this->postJson("/api/toys/$toy/distributions", $distribution)->assertNoContent();
        $this->postJson("/api/toys/$toy/distributions", array_replace($distribution, ['quantity' => 5]))->assertUnprocessable();

        $central = InventoryBalance::query()->where('toy_id', $toy)->whereNull('delivery_point_id')->firstOrFail();
        $destination = InventoryBalance::query()->where('toy_id', $toy)->where('delivery_point_id', $point->id)->firstOrFail();
        $this->assertSame(4, $central->on_hand_quantity);
        $this->assertSame(3, $destination->on_hand_quantity);
        $this->assertDatabaseHas('inventory_movements', ['inventory_balance_id' => $central->id, 'on_hand_delta' => -3, 'created_by' => $actor->id]);
        $this->assertDatabaseHas('inventory_movements', ['inventory_balance_id' => $destination->id, 'on_hand_delta' => 3, 'created_by' => $actor->id]);
        $this->assertDatabaseHas('toys', ['id' => $historicalToy->id, 'toy_category_id' => $historicalToy->toy_category_id]);
        $this->getJson('/api/toys')->assertOk()
            ->assertJsonFragment(['id' => $toy, 'available' => 7, 'status' => 'Disponible'])
            ->assertJsonFragment(['id' => $historicalToy->id, 'available' => 0, 'status' => 'Sin stock']);

        foreach (['/api/toy-categories', '/api/suppliers', '/api/purchases'] as $route) {
            $this->getJson($route)->assertNotFound();
            $this->postJson($route)->assertNotFound();
        }
        $this->getJson('/api/reports/costs')->assertNotFound();
    }

    public function test_stock_movements_protect_reserved_units_and_are_read_only_by_http(): void
    {
        $actor = $this->authenticate(RoleNames::ADMINISTRATOR);
        [$toy, $point] = $this->pair();
        $service = app(InventoryService::class);
        $move = $service->adjust($actor, $toy->id, $point->id, 5, 'Conteo inicial');
        $balance = InventoryBalance::query()->findOrFail($move->inventory_balance_id);
        $balance->update(['reserved_quantity' => 2]);
        $this->postJson('/api/inventory/movements', ['toy_id' => $toy->id, 'delivery_point_id' => $point->id, 'quantity' => 100])
            ->assertStatus(405);
        $this->putJson('/api/inventory/minimum', ['toy_id' => $toy->id, 'delivery_point_id' => $point->id, 'minimum_quantity' => 10])
            ->assertNotFound();

        try {
            $service->adjust($actor, $toy->id, $point->id, -4, 'Excede disponibilidad');
            $this->fail('La salida debe cubrir las reservas.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quantity', $exception->errors());
        }
        $this->assertSame(5, $balance->fresh()->on_hand_quantity);
        $service->adjust($actor, $toy->id, $point->id, -3, 'Salida de bodega');
        $this->getJson('/api/inventory/alerts?status=out&delivery_point_id='.$point->id)->assertOk()->assertJsonPath('data.0.available_quantity', 0);
        $this->getJson('/api/inventory/movements?toy_id='.$toy->id.'&movement_type=ajuste')
            ->assertOk()->assertJsonPath('total', 2)->assertJsonPath('data.0.actor.id', $actor->id);
        $this->assertDatabaseHas('inventory_movements', ['id' => $move->id, 'inventory_balance_id' => $balance->id]);
    }

    public function test_guest_and_delivery_role_cannot_read_or_write_inventory(): void
    {
        [$toy] = $this->pair();
        $requests = [
            ['GET', '/api/toys'], ['POST', '/api/toys'],
            ['POST', "/api/toys/{$toy->id}/replenishments"], ['POST', "/api/toys/{$toy->id}/distributions"],
            ['GET', '/api/inventory/balances'], ['GET', '/api/inventory/alerts'], ['GET', '/api/inventory/movements'],
        ];
        foreach ($requests as [$method, $path]) {
            $this->json($method, $path)->assertUnauthorized();
        }
        $this->authenticate(RoleNames::DELIVERER);
        foreach ($requests as [$method, $path]) {
            $this->json($method, $path)->assertForbidden();
        }
    }

    #[DataProvider('inventoryRoles')]
    public function test_only_administrator_can_register_central_stock(string $role, int $readStatus, int $writeStatus): void
    {
        $this->authenticate($role);
        $this->getJson('/api/toys')->assertStatus($readStatus);
        $this->postJson('/api/toys', ['name' => 'Juguete E1', 'sku' => 'SKU-ROLE', 'quantity' => 1])->assertStatus($writeStatus);
        $this->getJson('/api/toy-categories')->assertNotFound();
    }

    public static function inventoryRoles(): array
    {
        return [
            [RoleNames::ADMINISTRATOR, 200, 201],
            [RoleNames::COORDINATOR, 200, 403],
            [RoleNames::MANAGER, 403, 403],
        ];
    }

    public function test_stock_creation_returns_its_sorted_page_and_rolls_back_when_receipt_fails(): void
    {
        $this->authenticate(RoleNames::ADMINISTRATOR);
        for ($i = 1; $i <= 25; $i++) {
            Toy::query()->create(['sku' => 'E12-FILL-'.$i, 'name' => 'AAA Prueba '.$i]);
        }
        $payload = ['sku' => 'E12-NEW', 'name' => 'ZZZ Juguete nuevo', 'quantity' => 3];
        $this->postJson('/api/toys', array_replace($payload, ['quantity' => 0]))->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $id = $this->postJson('/api/toys', $payload)->assertCreated()->assertJsonPath('page', 2)->json('data.id');
        $this->getJson('/api/toys?page=2')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.available', 3);

        $depleted = Toy::query()->create(['sku' => 'E12-DEPLETED', 'name' => 'BBB Juguete agotado']);
        $this->getJson('/api/toys?page=2')->assertOk()->assertJsonFragment(['sku' => 'E12-DEPLETED', 'status' => 'Sin stock']);
        $this->postJson("/api/toys/{$depleted->id}/replenishments", ['quantity' => 2])->assertNoContent();
        $this->getJson('/api/toys?page=2')->assertOk()->assertJsonFragment(['sku' => 'E12-DEPLETED', 'status' => 'Disponible', 'available' => 2]);

        $balances = InventoryBalance::count();
        $movements = InventoryMovement::count();
        $this->mock(InventoryService::class, fn ($mock) => $mock->shouldReceive('receiveCentral')->once()->andThrow(new \RuntimeException('Synthetic check')));
        $this->postJson('/api/toys', array_replace($payload, ['sku' => 'E12-ROLLBACK']))->assertServerError();
        $this->assertDatabaseMissing('toys', ['sku' => 'E12-ROLLBACK']);
        $this->assertDatabaseCount('inventory_balances', $balances);
        $this->assertDatabaseCount('inventory_movements', $movements);
    }

    private function authenticate(string $role): User
    {
        $password = Str::random(32);
        $user = User::factory()->create(['password' => $password]);
        $user->assignRole($role);
        $response = $this->postJson('/api/login', ['email' => $user->email, 'password' => $password])->assertOk();
        $cookie = $response->getCookie(config('session.cookie'), false);
        $this->assertNotNull($cookie);
        $this->withCookie($cookie->getName(), $cookie->getValue());

        return $user;
    }

    private function pair(): array
    {
        $category = ToyCategory::query()->create(['name' => 'Categoría C2']);
        $toy = Toy::query()->create(['toy_category_id' => $category->id, 'sku' => 'C2', 'name' => 'Juguete C2']);
        $sector = Sector::query()->create(['code' => 'C2', 'name' => 'Sector C2']);
        $point = DeliveryPoint::query()->create(['sector_id' => $sector->id, 'code' => 'C2', 'name' => 'Punto C2']);

        return [$toy, $point];
    }
}

<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\CampaignRegistration;
use App\Models\Child;
use App\Models\DeliveryPoint;
use App\Models\Guardian;
use App\Models\InventoryBalance;
use App\Models\Organization;
use App\Models\Sector;
use App\Models\Toy;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\MunicipalPlanning;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Phar;
use PharData;
use Tests\TestCase;

class MunicipalPlanningTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private Campaign $campaign;

    private Campaign $otherCampaign;

    private DeliveryPoint $north;

    private DeliveryPoint $south;

    private Organization $neighbours;

    private Organization $kindergarten;

    private Guardian $guardian;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        DB::selectOne("select set_config('TimeZone', 'UTC', true)");
        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(RoleNames::ADMINISTRATOR);
        $this->campaign = Campaign::query()->create(['name' => 'Campaña E34', 'year' => 2026, 'status' => 'open', 'starts_on' => '2026-11-01']);
        $this->otherCampaign = Campaign::query()->create(['name' => 'Otra campaña E34', 'year' => 2025, 'status' => 'open', 'starts_on' => '2025-11-01']);
        $north = Sector::query()->create(['code' => 'N-E34', 'name' => 'Norte sintético']);
        $south = Sector::query()->create(['code' => 'S-E34', 'name' => 'Sur sintético']);
        $this->north = DeliveryPoint::query()->create(['code' => 'NP-E34', 'name' => 'Punto norte', 'sector_id' => $north->id]);
        $this->south = DeliveryPoint::query()->create(['code' => 'SP-E34', 'name' => 'Punto sur', 'sector_id' => $south->id]);
        $this->neighbours = Organization::query()->create(['name' => '=Junta sintética', 'type' => 'junta_vecinos', 'sector_id' => $north->id]);
        $this->kindergarten = Organization::query()->create(['name' => 'Jardín sintético', 'type' => 'jardin_infantil', 'sector_id' => $south->id]);
        $this->guardian = Guardian::query()->create([
            'first_name' => 'Persona adulta', 'last_name' => 'Sintética',
            'rut_ciphertext' => 'valor sintético', 'rut_hmac' => hash('sha256', 'e34-guardian'),
        ]);
        $this->actingAs($this->admin, 'web');
    }

    public function test_cohort_and_inventory_reconcile_without_counting_aliases_or_treating_reserves_as_available(): void
    {
        $toy = Toy::query()->create(['sku' => 'E34-A', 'name' => 'Juguete A']);
        $inactiveToy = Toy::query()->create(['sku' => 'E34-B', 'name' => 'Juguete B', 'is_active' => false]);
        $north = $this->balance($toy, $this->north, 2, 2);
        $south = $this->balance($toy, $this->south, 1, 1);
        $this->balance($toy, null, 1, 0);
        $this->balance($inactiveToy, null, 2, 0);

        $delivered = $this->entry('validated', 'entregado', $this->north, $this->neighbours, '2026-11-01', 'F');
        $pendingNorth = $this->entry('validated', 'juguete_asignado', $this->north, $this->neighbours, '2022-11-01', 'M');
        $pendingSouth = $this->entry('validated', 'registrado', $this->south, $this->kindergarten, '2018-11-01', 'F');
        $reversed = $this->entry('validated', 'registrado', $this->south, $this->kindergarten, '2016-11-01', 'M');
        $observed = $this->entry('observed', 'juguete_asignado', $this->north, $this->neighbours, '2023-11-01', 'F');
        $possible = $this->entry('pending', 'registrado', $this->south, $this->kindergarten, '2019-11-01', null);
        $this->entry(null, 'registrado', $this->north, null, '2009-11-01', null);
        $alias = $this->entry('duplicate', 'registrado', $this->south, $this->kindergarten, '2026-11-01', 'F');
        $alias->child->forceFill(['municipal_canonical_id' => $delivered->child_id])->save();
        $this->entry('validated', 'anulado', $this->north, $this->neighbours, '2023-11-01', 'M');
        $external = $this->entry('validated', 'juguete_asignado', $this->south, $this->kindergarten, '2018-11-01', 'M', $this->otherCampaign);
        DB::table('municipal_registration_matches')->insert([
            'campaign_registration_id' => $possible->id, 'candidate_child_id' => $observed->child_id,
        ]);

        $this->assign($pendingNorth, $north, 'reservado');
        $this->assign($observed, $north, 'reservado');
        $this->assign($external, $south, 'reservado');
        $assigned = $this->assign($delivered, $north, 'entregado');
        $gift = $this->delivery($delivered, 'entregada');
        DB::table('delivery_items')->insert([
            'delivery_id' => $gift, 'campaign_registration_id' => $delivered->id, 'toy_assignment_id' => $assigned,
            'quantity' => 1, 'toy_name_snapshot' => $toy->name, 'toy_sku_snapshot' => $toy->sku,
        ]);
        $this->delivery($reversed, 'anulada');

        $summary = $this->plan()->assertOk()
            ->assertJsonPath('data.totals.registered', 9)->assertJsonPath('data.totals.unique_beneficiaries', 7)
            ->assertJsonPath('data.totals.preliminary', 7)->assertJsonPath('data.totals.validated', 4)
            ->assertJsonPath('data.totals.needs_review', 3)->assertJsonPath('data.totals.pending_validation', 1)
            ->assertJsonPath('data.totals.observed', 1)->assertJsonPath('data.totals.historical', 1)
            ->assertJsonPath('data.totals.possible_duplicates', 2)->assertJsonPath('data.totals.confirmed_duplicates', 1)
            ->assertJsonPath('data.totals.cancelled', 1)->assertJsonPath('data.totals.validated_delivered', 1)
            ->assertJsonPath('data.totals.validated_pending', 3)->assertJsonPath('data.totals.effective_deliveries', 1)
            ->assertJsonPath('data.totals.delivered_units', 1)->assertJsonPath('data.delivery_progress', 25)
            ->assertJsonPath('data.validation_progress', 57.1)->assertJsonPath('data.inventory.physical', 6)
            ->assertJsonPath('data.inventory.available', 3)->assertJsonPath('data.inventory.reserved', 3)
            ->assertJsonPath('data.inventory.central_physical', 3)->assertJsonPath('data.inventory.points_physical', 3)
            ->assertJsonPath('data.inventory.unavailable_unreserved', 2)->assertJsonPath('data.inventory.other_campaign_reservations', 1)
            ->assertJsonPath('data.inventory.reserved_validated_pending', 1)->assertJsonPath('data.inventory.covered_reservations', 1)
            ->assertJsonPath('data.inventory.blocked_reserved', 1)->assertJsonPath('data.inventory.observed_reserved', 1)
            ->assertJsonPath('data.inventory.deficit', 1)->assertJsonPath('data.inventory.surplus', 0)
            ->assertJsonMissingPath('data.child')->json('data');

        foreach (['territory', 'organization', 'age', 'sex', 'matrix', 'demographic'] as $group) {
            $this->assertSame(7, array_sum(array_column($summary['groups'][$group], 'preliminary')));
            $this->assertSame(4, array_sum(array_column($summary['groups'][$group], 'validated')));
        }
        $matrix = collect($summary['groups']['matrix']);
        $this->assertSame(1, $matrix->firstWhere('age_group', '0-3')['validated']);
        $this->assertSame(1, $matrix->firstWhere('age_group', 'unknown')['historical']);
        $this->assertSame(2, collect($summary['points'])->firstWhere('id', $this->south->id)['deficit']);

        $filters = [
            'campaign_id' => $this->campaign->id, 'year' => 2026, 'sector_id' => $this->south->sector_id,
            'point_id' => $this->south->id, 'organization_id' => $this->kindergarten->id, 'organization_type' => 'jardin_infantil',
            'validation_status' => 'validated', 'status' => 'registrado', 'age_group' => '8-10', 'sex' => 'F',
            'registration_from' => '2026-11-23', 'registration_to' => '2026-11-23', 'delivery_to' => '2026-11-23',
        ];
        $this->plan($filters)->assertOk()->assertJsonPath('data.totals.registered', 1)
            ->assertJsonPath('data.totals.validated_pending', 1)->assertJsonPath('data.inventory.validated_pending', 3);
        $this->getJson('/api/municipal-reviews?'.http_build_query($filters + ['planning' => 1]))->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $pendingSouth->id);

        $this->plan(['delivery_to' => '2026-11-23'])->assertOk()->assertJsonPath('data.deliveries_by_date.0.label', '2026-11-23')
            ->assertJsonPath('data.totals.effective_deliveries', 1);
        $this->plan(['delivery_from' => '2026-11-24'])->assertOk()->assertJsonPath('data.totals.effective_deliveries', 0)
            ->assertJsonPath('data.totals.validated_pending', 3)->assertJsonPath('data.deliveries_by_date', []);
        $this->plan(['campaign_id' => $this->otherCampaign->id])->assertOk()->assertJsonPath('data.totals.registered', 1)
            ->assertJsonPath('data.inventory.covered_reservations', 1);
        app(InventoryService::class)->distribute($this->admin, $toy, $this->south->id, 1);
        $this->plan()->assertOk()->assertJsonPath('data.inventory.physical', 6)
            ->assertJsonPath('data.inventory.deficit', 1)->assertJsonPath('data.points.1.deficit', 1);

        $this->verifyWorkbook();
    }

    public function test_empty_campaign_and_permissions(): void
    {
        $this->plan()->assertOk()->assertJsonPath('data.totals.preliminary', 0)->assertJsonPath('data.totals.validated', 0);
        $this->plan(['year' => 2025])->assertUnprocessable()->assertJsonValidationErrors('year');
        $this->plan(['registration_from' => '2026-11-24', 'registration_to' => '2026-11-23'])
            ->assertUnprocessable()->assertJsonValidationErrors('registration_to');
        foreach ([RoleNames::MANAGER, RoleNames::DELIVERER, RoleNames::COORDINATOR] as $role) {
            $actor = User::factory()->create();
            $actor->assignRole($role);
            $actor->givePermissionTo(['reports.view', 'campaigns.view']);
            auth()->forgetGuards();
            $this->actingAs($actor, 'web');
            $this->plan()->assertForbidden();
            $this->postJson('/api/municipal-planning/export', ['campaign_id' => $this->campaign->id])->assertForbidden();
        }
    }

    public function test_aggregation_handles_one_thousand_records_with_a_single_snapshot_query(): void
    {
        DB::statement(<<<'SQL'
            WITH people AS (
                INSERT INTO children (first_name, last_name, birth_date, sex, sector_id, created_by)
                SELECT 'Dato ' || g.i, 'Sintético', '2022-11-01', 'F', ?, ?
                FROM generate_series(1,1000) AS g(i) RETURNING id
            ), numbered AS (
                SELECT id, row_number() OVER (ORDER BY id) AS n FROM people
            )
            INSERT INTO campaign_registrations (campaign_id, child_id, delivery_point_id, organization_id, sequence_number, code, status, registered_at, created_by, validation_status)
            SELECT ?, id, ?, ?, n, 'NAV-2026-' || lpad(n::text,6,'0'), 'registrado', '2026-11-23T13:00:00Z', ?,
                   CASE WHEN n <= 600 THEN 'validated' ELSE 'pending' END
            FROM numbered
            SQL, [$this->north->sector_id, $this->admin->id, $this->campaign->id, $this->north->id, $this->neighbours->id, $this->admin->id]);

        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $snapshot = app(MunicipalPlanning::class)->snapshot($this->campaign, ['campaign_id' => $this->campaign->id]);
            $this->assertCount(1, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertSame(1000, $snapshot['totals']['preliminary']);
        $this->assertSame(600, $snapshot['totals']['validated']);
        $this->assertSame(400, $snapshot['totals']['needs_review']);
        $this->assertSame(600, $snapshot['inventory']['deficit']);
        $this->assertLessThan(20000, strlen(json_encode($snapshot, JSON_THROW_ON_ERROR)));
    }

    private function plan(array $filters = [])
    {
        return $this->getJson('/api/municipal-planning?'.http_build_query($filters + ['campaign_id' => $this->campaign->id]));
    }

    private function entry(?string $validation, string $status, DeliveryPoint $point, ?Organization $organization, string $birth, ?string $sex, ?Campaign $campaign = null): CampaignRegistration
    {
        $campaign ??= $this->campaign;
        $child = Child::query()->create([
            'first_name' => 'Menor sintético', 'last_name' => 'PRIVADO-E34', 'birth_date' => $birth, 'sex' => $sex,
            'sector_id' => $organization?->sector_id, 'created_by' => $this->admin->id,
        ]);
        $this->sequence++;

        return CampaignRegistration::query()->create([
            'campaign_id' => $campaign->id, 'child_id' => $child->id, 'delivery_point_id' => $point->id, 'organization_id' => $organization?->id,
            'sequence_number' => $this->sequence, 'code' => sprintf('NAV-%d-%06d', $campaign->year, $this->sequence), 'status' => $status,
            'registered_at' => '2026-11-24T02:59:00Z', 'created_by' => $this->admin->id, 'validation_status' => $validation,
            'cancelled_at' => $status === 'anulado' ? '2026-11-24T04:00:00Z' : null,
            'cancellation_reason' => $status === 'anulado' ? 'Anulación sintética' : null,
        ]);
    }

    private function balance(Toy $toy, ?DeliveryPoint $point, int $physical, int $reserved): InventoryBalance
    {
        return InventoryBalance::query()->create([
            'toy_id' => $toy->id, 'delivery_point_id' => $point?->id, 'on_hand_quantity' => $physical, 'reserved_quantity' => $reserved,
        ]);
    }

    private function assign(CampaignRegistration $entry, InventoryBalance $balance, string $status): int
    {
        return DB::table('toy_assignments')->insertGetId([
            'campaign_registration_id' => $entry->id, 'delivery_point_id' => $entry->delivery_point_id, 'inventory_balance_id' => $balance->id,
            'quantity' => 1, 'status' => $status, 'assigned_by' => $this->admin->id, 'reserved_at' => '2026-11-22T12:00:00Z',
            'delivered_at' => $status === 'entregado' ? '2026-11-24T02:59:00Z' : null,
        ]);
    }

    private function delivery(CampaignRegistration $entry, string $status): int
    {
        $link = DB::table('child_guardians')->insertGetId([
            'child_id' => $entry->child_id, 'guardian_id' => $this->guardian->id, 'relationship' => 'tutor',
            'authorized_to_collect' => true, 'created_by' => $this->admin->id,
        ]);
        $void = $status === 'anulada' ? [
            'voided_by' => $this->admin->id, 'void_approved_by' => User::factory()->create()->id,
            'voided_at' => '2026-11-24T04:00:00Z', 'void_reason' => 'Reversión sintética',
        ] : [];

        return DB::table('deliveries')->insertGetId([
            'campaign_registration_id' => $entry->id, 'child_id' => $entry->child_id, 'status' => $status,
            'recipient_type' => 'apoderado', 'receiver_guardian_id' => $this->guardian->id, 'receiver_guardian_link_id' => $link,
            'recipient_name_snapshot' => 'Adulto sintético', 'delivered_by' => $this->admin->id, 'delivered_at' => '2026-11-24T02:59:00Z',
        ] + $void);
    }

    private function verifyWorkbook(): void
    {
        $payload = $this->postJson('/api/municipal-planning/export', ['campaign_id' => $this->campaign->id, 'sector_id' => $this->north->sector_id])
            ->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->getContent();
        $file = sys_get_temp_dir().DIRECTORY_SEPARATOR.'planning-'.bin2hex(random_bytes(8)).'.zip';
        file_put_contents($file, $payload);
        try {
            $zip = new PharData($file);
            $xml = $zip['xl/worksheets/sheet1.xml']->getContent();
            $sheet = simplexml_load_string($xml);
            $this->assertNotFalse($sheet);
            $this->assertStringContainsString('=Junta sintética', $xml);
            $this->assertStringContainsString('inlineStr', $xml);
            $this->assertStringNotContainsString('<f>', $xml);
            $this->assertStringNotContainsString('PRIVADO-E34', $xml);
            $this->assertStringNotContainsString('Jardín sintético', $xml);
            $this->assertStringContainsString('Total del filtro', $xml);
            $this->assertStringContainsString('Existencias compartidas y déficit de toda la campaña', $xml);
            $this->assertSame('3', (string) $sheet->sheetData->row[1]->c[13]->v);
            $this->assertSame((string) $this->campaign->id, (string) ActivityLog::query()->where('event', 'planning.exported')->sole()->subject_id);
        } finally {
            unset($zip);
            Phar::unlinkArchive($file);
        }
    }
}

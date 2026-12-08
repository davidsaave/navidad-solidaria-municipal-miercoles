<?php

namespace Tests\Feature;

use App\Enums\RegistrationStatus;
use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\CampaignRegistration;
use App\Models\Child;
use App\Models\DeliveryPoint;
use App\Models\Guardian;
use App\Models\Sector;
use App\Models\User;
use App\Services\GuardianRegistrationService;
use App\Support\RoleNames;
use Database\Seeders\HistoricalCampaignSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** CR-09: proyección de compras con campañas históricas, tasas reales de entrega y desglose por territorio, edad y sexo. */
class MunicipalProjectionTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private Guardian $guardian;

    private Campaign $target;

    private Campaign $first;

    private Campaign $second;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(RoleNames::ADMINISTRATOR);
        $this->guardian = app(GuardianRegistrationService::class)->create($this->admin, ['first_name' => 'Adulto', 'last_name' => 'Sintético M5', 'rut' => '11.111.111-1']);

        $north = Sector::query()->create(['code' => 'M5-N', 'name' => 'Territorio Norte M5']);
        $south = Sector::query()->create(['code' => 'M5-S', 'name' => 'Territorio Sur M5']);
        $northPoint = DeliveryPoint::query()->create(['sector_id' => $north->id, 'code' => 'M5-PN', 'name' => 'Punto Norte M5']);
        $southPoint = DeliveryPoint::query()->create(['sector_id' => $south->id, 'code' => 'M5-PS', 'name' => 'Punto Sur M5']);
        $this->first = Campaign::query()->create(['name' => 'Histórica M5 A', 'year' => 2024, 'status' => 'closed', 'starts_on' => '2024-12-01']);
        $this->second = Campaign::query()->create(['name' => 'Histórica M5 B', 'year' => 2025, 'status' => 'closed', 'starts_on' => '2025-12-01']);
        $this->target = Campaign::query()->create(['name' => 'Proyectada M5', 'year' => 2026, 'status' => 'open', 'starts_on' => '2026-12-01']);

        // 2024: Norte 4 niñas de 5 años (2 entregadas); Sur 2 niños de 9 años (2 entregados).
        $this->registrations($this->first, $northPoint, 4, 2, 'F', 2019);
        $this->registrations($this->second, $northPoint, 6, 3, 'F', 2020);
        $this->registrations($this->first, $southPoint, 2, 2, 'M', 2015);
        $this->registrations($this->second, $southPoint, 3, 3, 'M', 2016);
        // Las inscripciones anuladas no cuentan como demanda.
        $this->registrations($this->second, $northPoint, 1, 0, 'F', 2020, RegistrationStatus::Cancelled);
        $this->registrations($this->target, $northPoint, 2, 0, 'F', 2021);
    }

    public function test_projection_uses_history_real_delivery_rates_and_growth(): void
    {
        $this->actingAs($this->admin);
        $data = $this->getJson('/api/municipal-projection?campaign_id='.$this->target->id.'&margin_pct=10')->assertOk()->json('data');

        $this->assertSame([2024, 2025], array_column($data['history'], 'year'));
        $this->assertSame([6, 9], array_column($data['history'], 'registered'));
        $this->assertSame([4, 6], array_column($data['history'], 'delivered'));
        $this->assertEquals(50.0, $data['assumptions']['growth_pct']);
        $this->assertSame(9, $data['assumptions']['baseline_registered']);
        $this->assertSame(2, $data['current_registered']);

        // Demanda 9 × 1,5 = 13,5: Norte 2/3 con 50 % de entrega y Sur 1/3 con 100 %.
        $this->assertSame(14, $data['totals']['projected_demand']);
        $this->assertSame(9, $data['totals']['projected_deliveries']);
        $this->assertSame(10, $data['totals']['purchase']);
        $territories = collect($data['territory'])->keyBy('territory');
        $this->assertEquals(50.0, $territories['Territorio Norte M5']['delivery_rate']);
        $this->assertEquals(100.0, $territories['Territorio Sur M5']['delivery_rate']);
        $this->assertSame(5, $territories['Territorio Norte M5']['purchase']);
        $this->assertSame(5, $territories['Territorio Sur M5']['purchase']);
        $ages = collect($data['age'])->keyBy('age_group');
        $this->assertSame(5, $ages['4-7']['purchase']);
        $this->assertSame(5, $ages['8-10']['purchase']);
        $this->assertSame(0, $ages['0-3']['purchase']);
        $this->assertSame(5, collect($data['sex'])->firstWhere('sex', 'F')['purchase']);
        $this->assertSame(5, collect($data['matrix'])->first(fn ($row) => $row['age_group'] === '8-10' && $row['sex'] === 'M')['purchase']);
    }

    public function test_history_and_growth_can_be_chosen_and_are_validated(): void
    {
        $this->actingAs($this->admin);
        $url = '/api/municipal-projection?campaign_id='.$this->target->id;

        $only = $this->getJson($url.'&history_ids[]='.$this->second->id.'&growth_pct=0&margin_pct=0')->assertOk()->json('data');
        $this->assertSame('manual', $only['assumptions']['growth_source']);
        $this->assertSame(9, $only['totals']['projected_demand']);
        $this->assertSame(6, $only['totals']['projected_deliveries']);
        $this->assertSame(6, $only['totals']['purchase']);

        $this->getJson($url.'&history_ids[]='.$this->target->id)->assertUnprocessable()->assertJsonValidationErrors('history_ids');
        $this->getJson($url.'&margin_pct=80')->assertUnprocessable()->assertJsonValidationErrors('margin_pct');
        $this->getJson('/api/municipal-projection?campaign_id='.$this->first->id)->assertOk()
            ->assertJsonPath('data.assumptions.history_campaigns', 0)->assertJsonPath('data.totals.purchase', 0);

        $coordinator = User::factory()->create();
        $coordinator->assignRole(RoleNames::COORDINATOR);
        $this->actingAs($coordinator)->getJson($url)->assertForbidden();
    }

    public function test_projection_exports_a_tender_workbook_and_is_audited(): void
    {
        $this->actingAs($this->admin);
        $body = $this->postJson('/api/municipal-projection/export', ['campaign_id' => $this->target->id, 'margin_pct' => 10])
            ->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->getContent();
        $this->assertStringStartsWith('PK', $body);
        $this->assertTrue(ActivityLog::query()->where('event', 'projection.exported')->exists());
    }

    public function test_synthetic_history_seeder_feeds_the_projection(): void
    {
        $this->seed(HistoricalCampaignSeeder::class);
        $this->seed(HistoricalCampaignSeeder::class);
        $this->assertSame(3, Campaign::query()->where('name', 'like', 'Campaña histórica sintética %')->count());

        $this->actingAs($this->admin);
        $data = $this->getJson('/api/municipal-projection?campaign_id='.$this->target->id)->assertOk()->json('data');
        $synthetic = collect($data['history'])->filter(fn ($item) => str_starts_with($item['name'], 'Campaña histórica sintética'));
        $this->assertSame([90, 105, 120], $synthetic->pluck('registered')->values()->all());
        $this->assertGreaterThan(0, $data['totals']['purchase']);
        $this->assertCount(5, $data['territory']);
    }

    private function registrations(Campaign $campaign, DeliveryPoint $point, int $count, int $delivered, string $sex, int $birthYear, RegistrationStatus $status = RegistrationStatus::Registered): void
    {
        for ($index = 0; $index < $count; $index++) {
            $this->sequence++;
            $child = Child::query()->create([
                'first_name' => 'Niño '.$this->sequence, 'last_name' => 'Sintético M5', 'birth_date' => $birthYear.'-06-15', 'sex' => $sex,
                'sector_id' => $point->sector_id, 'status' => 'active', 'duplicate_review_status' => 'no_aplica', 'created_by' => $this->admin->id,
            ]);
            $entry = CampaignRegistration::query()->create([
                'campaign_id' => $campaign->id, 'child_id' => $child->id, 'delivery_point_id' => $point->id,
                'sequence_number' => $this->sequence, 'code' => 'M5-'.$campaign->year.'-'.str_pad((string) $this->sequence, 6, '0', STR_PAD_LEFT),
                'status' => $index < $delivered ? RegistrationStatus::Delivered : $status,
                'registered_at' => $campaign->starts_on, 'created_by' => $this->admin->id,
            ] + ($status === RegistrationStatus::Cancelled ? ['cancelled_at' => $campaign->starts_on, 'cancellation_reason' => 'Anulación sintética'] : []));
            if ($index < $delivered) {
                $link = DB::table('child_guardians')->insertGetId([
                    'child_id' => $child->id, 'guardian_id' => $this->guardian->id, 'relationship' => 'tutor',
                    'authorized_to_collect' => true, 'created_by' => $this->admin->id,
                ]);
                DB::table('deliveries')->insert([
                    'campaign_registration_id' => $entry->id, 'child_id' => $child->id, 'status' => 'entregada',
                    'recipient_type' => 'apoderado', 'receiver_guardian_id' => $this->guardian->id, 'receiver_guardian_link_id' => $link,
                    'recipient_name_snapshot' => 'Adulto sintético', 'delivered_by' => $this->admin->id, 'delivered_at' => $campaign->starts_on,
                ]);
            }
        }
    }
}

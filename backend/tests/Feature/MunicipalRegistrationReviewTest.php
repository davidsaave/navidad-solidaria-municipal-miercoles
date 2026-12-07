<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignRegistration;
use App\Models\DeliveryPoint;
use App\Models\Sector;
use App\Models\User;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MunicipalRegistrationReviewTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private Campaign $campaign;

    private DeliveryPoint $point;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(RoleNames::ADMINISTRATOR);
        $this->actingAs($this->admin);
        $sector = Sector::query()->create(['code' => 'E33', 'name' => 'Territorio sintético E33']);
        $this->campaign = Campaign::query()->create(['name' => 'Campaña sintética', 'year' => 2024, 'status' => 'open', 'starts_on' => '2024-02-29']);
        $this->point = DeliveryPoint::query()->create(['name' => 'Punto sintético', 'code' => 'P-E33', 'sector_id' => $sector->id]);
        $this->point->schedules()->create(['campaign_id' => $this->campaign->id, 'delivery_date' => '2024-02-29', 'starts_at' => '09:00', 'ends_at' => '12:00']);
    }

    public function test_reference_day_leap_year_and_all_age_bands_are_consistent(): void
    {
        foreach ([
            ['2024-02-29', 0, '0-3'],
            ['2020-03-01', 3, '0-3'],
            ['2020-02-29', 4, '4-7'],
            ['2016-03-01', 7, '4-7'],
            ['2016-02-29', 8, '8-10'],
            ['2014-02-28', 10, '8-10'],
        ] as $index => [$birth, $age, $group]) {
            $payload = $this->payload('Persona '.$index, $birth);
            $this->postJson('/api/campaign-registrations', $payload)->assertCreated()
                ->assertJsonPath('data.child.age_at_campaign_reference', $age)
                ->assertJsonPath('data.child.age_group', $group)
                ->assertJsonPath('data.validation_status', 'pending');
        }
        $this->postJson('/api/campaign-registrations', $this->payload('Once', '2013-02-28'))->assertUnprocessable();
        $this->postJson('/api/campaign-registrations', $this->payload('Posterior', '2024-03-01'))->assertUnprocessable();
        $this->getJson('/api/dashboard?campaign_id='.$this->campaign->id)->assertOk()
            ->assertJsonPath('data.series.registrations_by_age_group.0.label', '0-3')
            ->assertJsonPath('data.series.registrations_by_age_group.0.value', 2);
        $this->getJson('/api/reports/registrations?campaign_id='.$this->campaign->id)->assertOk()
            ->assertJsonPath('data.0.age_group', '8-10')->assertJsonPath('data.0.sex', 'F');
    }

    public function test_review_requires_reason_and_resolves_matches_without_an_automatic_merge(): void
    {
        $payload = $this->payload('Gemela', '2020-02-29');
        $first = $this->postJson('/api/campaign-registrations', $payload)->assertCreated()->json('data');
        $duplicate = $this->postJson('/api/campaign-registrations', $payload)->assertConflict();
        $candidate = $duplicate->json('data.0.id');
        $second = $this->postJson('/api/campaign-registrations', $payload + [
            'duplicate_resolution' => 'new_record', 'duplicate_candidates_reviewed' => [$candidate],
        ])->assertCreated()->json('data');
        $this->assertNotSame($first['child']['id'], $second['child']['id']);
        $url = '/api/municipal-reviews/'.$second['id'];
        $match = $this->getJson($url)->assertOk()->json('data.matches.0.id');
        $this->postJson($url.'/decisions', ['decision' => 'validated'])->assertUnprocessable();
        $this->postJson($url.'/decisions', ['decision' => 'observed'])->assertUnprocessable();
        $this->postJson($url.'/decisions', ['decision' => 'observed', 'reason' => 'Comprobar antecedentes'])->assertOk()
            ->assertJsonPath('data.validation_status', 'observed')->assertJsonPath('data.status', 'registrado');
        $this->postJson($url.'/decisions', ['decision' => 'distinct', 'match_id' => $match, 'reason' => 'Identidades verificadas por separado'])
            ->assertOk()->assertJsonPath('data.matches.0.resolution', 'distinct');
        $this->postJson($url.'/decisions', ['decision' => 'validated'])->assertOk()
            ->assertJsonPath('data.validation_status', 'validated')->assertJsonCount(3, 'data.history');

        $manager = User::factory()->create();
        $manager->assignRole(RoleNames::MANAGER);
        $this->actingAs($manager)->getJson($url)->assertForbidden();
        $this->postJson($url.'/decisions', ['decision' => 'validated'])->assertForbidden();
    }

    public function test_confirming_a_duplicate_preserves_both_people_and_prevents_validation(): void
    {
        $payload = $this->payload('Coincidencia', '2020-02-29');
        $original = $this->postJson('/api/campaign-registrations', $payload)->assertCreated()->json('data');
        $alias = $this->postJson('/api/campaign-registrations', $payload + [
            'duplicate_resolution' => 'new_record', 'duplicate_candidates_reviewed' => [$original['child']['id']],
        ])->assertCreated()->json('data');
        $url = '/api/municipal-reviews/'.$alias['id'];
        $match = $this->getJson($url)->assertOk()->json('data.matches.0.id');
        $this->postJson($url.'/decisions', ['decision' => 'duplicate', 'match_id' => $match, 'reason' => 'Identidad confirmada por revisión municipal'])
            ->assertOk()->assertJsonPath('data.validation_status', 'duplicate');
        $this->assertDatabaseHas('children', ['id' => $alias['child']['id'], 'municipal_canonical_id' => $original['child']['id']]);
        $this->postJson($url.'/decisions', ['decision' => 'validated'])->assertConflict();
        $this->assertSame('registrado', CampaignRegistration::query()->findOrFail($alias['id'])->status->value);
        $this->assertSame(0, DB::table('campaign_effective_awards')->count());

        $originalEntry = CampaignRegistration::query()->findOrFail($original['id']);
        $aliasEntry = CampaignRegistration::query()->findOrFail($alias['id']);
        $deliveryId = $this->effectiveDelivery($originalEntry);
        try {
            DB::transaction(fn () => $this->effectiveDelivery($aliasEntry));
            $this->fail('PostgreSQL aceptó una segunda entrega para la misma identidad.');
        } catch (QueryException $error) {
            $this->assertSame('23505', $error->errorInfo[0]);
            $this->assertStringContainsString('campaign_effective_awards_pkey', $error->errorInfo[2]);
        }
        $this->assertDatabaseHas('campaign_effective_awards', [
            'delivery_id' => $deliveryId, 'campaign_id' => $this->campaign->id, 'child_id' => $originalEntry->child_id,
        ]);
        $this->assertDatabaseMissing('deliveries', ['campaign_registration_id' => $aliasEntry->id]);
    }

    private function effectiveDelivery(CampaignRegistration $entry): int
    {
        $link = DB::table('child_guardians')->where('child_id', $entry->child_id)->whereNull('ended_at')->first();

        return DB::table('deliveries')->insertGetId([
            'campaign_registration_id' => $entry->id, 'child_id' => $entry->child_id, 'status' => 'entregada',
            'recipient_type' => 'apoderado', 'receiver_guardian_id' => $link->guardian_id, 'receiver_guardian_link_id' => $link->id,
            'recipient_name_snapshot' => 'Persona adulta sintética', 'delivered_by' => $this->admin->id, 'delivered_at' => now(),
        ]);
    }

    private function payload(string $name, string $birth): array
    {
        return [
            'campaign_id' => $this->campaign->id, 'delivery_point_id' => $this->point->id,
            'child' => ['first_name' => $name, 'last_name' => 'Sintético E33', 'birth_date' => $birth, 'sex' => 'F', 'sector_id' => $this->point->sector_id],
            'guardian' => ['first_name' => 'Persona adulta', 'last_name' => 'Sintética', 'rut' => '11.111.111-1'],
            'relationship' => 'madre', 'authorized_to_collect' => true,
        ];
    }
}

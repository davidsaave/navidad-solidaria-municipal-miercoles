<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\CampaignRegistration;
use App\Models\Child;
use App\Models\DeliveryPoint;
use App\Models\Sector;
use App\Models\User;
use App\Services\MunicipalRegistrationReview;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** CR-04 (identificación con RUT o IPE) y CR-05 (duplicidad justificada). */
class ChildDocumentAndDuplicateTest extends TestCase
{
    use DatabaseTransactions;

    private const JUSTIFICATION = 'La familia se trasladó y el niño quedó inscrito en otro punto.';

    private Campaign $campaign;

    private DeliveryPoint $point;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole(RoleNames::ADMINISTRATOR);
        $this->actingAs($admin);
        $sector = Sector::query()->create(['code' => 'M2', 'name' => 'Territorio sintético M2']);
        $this->campaign = Campaign::query()->create(['name' => 'Campaña sintética M2', 'year' => 2026, 'status' => 'open', 'starts_on' => '2026-12-01']);
        $this->point = DeliveryPoint::query()->create(['name' => 'Punto sintético M2', 'code' => 'P-M2', 'sector_id' => $sector->id]);
        $this->point->schedules()->create(['campaign_id' => $this->campaign->id, 'delivery_date' => '2026-12-20', 'starts_at' => '09:00', 'ends_at' => '12:00']);
    }

    public function test_child_can_be_identified_with_rut_or_ipe_and_each_document_is_validated(): void
    {
        $this->postJson('/api/campaign-registrations', $this->payload('Rut', ['document_type' => 'rut', 'document_number' => '12.345.678-9']))
            ->assertUnprocessable()->assertJsonValidationErrors('rut');
        foreach (['ABC', '1234', 'IPE-SIN-NUM', 'IPE#12345'] as $invalid) {
            $this->postJson('/api/campaign-registrations', $this->payload('Ipe', ['document_type' => 'ipe', 'document_number' => $invalid]))
                ->assertUnprocessable()->assertJsonValidationErrors('ipe');
        }
        $this->postJson('/api/campaign-registrations', $this->payload('Sin tipo', ['document_type' => 'pasaporte', 'document_number' => '123456']))
            ->assertUnprocessable()->assertJsonValidationErrors('child.document_type');

        $this->postJson('/api/campaign-registrations', $this->payload('Ipe', ['document_type' => 'ipe', 'document_number' => 'ipe-100.200a']))
            ->assertCreated()->assertJsonPath('data.child.document_type', 'ipe');
        $this->postJson('/api/campaign-registrations', $this->payload('Rut', ['document_type' => 'rut', 'document_number' => '12.345.678-5']))
            ->assertCreated()->assertJsonPath('data.child.document_type', 'rut');
        $this->postJson('/api/campaign-registrations', $this->payload('Histórico', ['rut' => '7.654.321-6']))
            ->assertCreated()->assertJsonPath('data.child.document_type', 'rut');
        $this->postJson('/api/campaign-registrations', $this->payload('Sin documento', []))
            ->assertCreated()->assertJsonPath('data.child.document_type', null);

        $ipeChild = Child::query()->where('first_name', 'Ipe')->sole();
        $this->assertSame('ipe', $ipeChild->document_type);
        $this->assertStringNotContainsString('100200A', (string) $ipeChild->getRawOriginal('rut_ciphertext'));

        // Un RUT y un IPE con los mismos caracteres no se confunden.
        $this->getJson('/api/campaign-registrations?campaign_id='.$this->campaign->id.'&search=IPE100200A')
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.child.first_name', 'Ipe');
        $this->getJson('/api/campaign-registrations?campaign_id='.$this->campaign->id.'&search=12345678-5')
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.child.first_name', 'Rut');
    }

    public function test_registered_child_needs_a_justification_and_stays_observed_until_the_municipality_reviews_it(): void
    {
        $document = ['document_type' => 'ipe', 'document_number' => 'IPE555123'];
        $first = $this->postJson('/api/campaign-registrations', $this->payload('Repetido', $document))->assertCreated()->json('data');

        $this->postJson('/api/campaign-registrations', $this->payload('Repetido', $document))->assertConflict()
            ->assertJsonPath('code', 'DUPLICATE_REVIEW_REQUIRED')
            ->assertJsonPath('data.0.id', $first['child']['id'])
            ->assertJsonPath('data.0.registered_in_campaign', true);
        $this->postJson('/api/campaign-registrations', $this->payload('Repetido', $document) + [
            'duplicate_resolution' => 'use_existing', 'canonical_child_id' => $first['child']['id'],
        ])->assertUnprocessable()->assertJsonValidationErrors('duplicate_justification');
        $this->postJson('/api/campaign-registrations', $this->payload('Repetido', $document) + ['duplicate_resolution' => 'justified'])
            ->assertUnprocessable()->assertJsonValidationErrors('duplicate_justification');

        $second = $this->postJson('/api/campaign-registrations', $this->payload('Repetido', $document) + [
            'duplicate_resolution' => 'justified', 'duplicate_justification' => self::JUSTIFICATION,
        ])->assertCreated()
            ->assertJsonPath('data.validation_status', 'observed')
            ->assertJsonPath('data.duplicate_justification', self::JUSTIFICATION)
            ->json('data');
        $this->assertNotSame($first['child']['id'], $second['child']['id']);
        $this->assertTrue(ActivityLog::query()->where('event', 'campaign_registration.duplicate_justified')->exists());

        $url = '/api/municipal-reviews/'.$second['id'];
        $review = $this->getJson($url)->assertOk()
            ->assertJsonPath('data.duplicate_justification', self::JUSTIFICATION)
            ->assertJsonPath('data.matches.0.same_document', true)
            ->json('data');

        $registration = CampaignRegistration::query()->with('child')->findOrFail($second['id']);
        $this->assertNotNull(MunicipalRegistrationReview::blockReason($registration));

        $this->postJson($url.'/decisions', ['decision' => 'duplicate', 'match_id' => $review['matches'][0]['id'], 'reason' => 'Es el mismo niño'])
            ->assertOk()->assertJsonPath('data.validation_status', 'duplicate');
        $this->assertSame('duplicate', ActivityLog::query()->where('event', 'municipal_review.decided')->latest('id')->first()->metadata['decision']);
        // La entrega duplicada sigue bloqueada: el registro queda vinculado al original.
        $registration = $registration->fresh('child');
        $this->assertNotNull(MunicipalRegistrationReview::blockReason($registration));
        $this->assertSame($first['child']['id'], $registration->child->municipal_canonical_id);
        $this->postJson($url.'/decisions', ['decision' => 'validated'])->assertStatus(409);
    }

    public function test_municipality_can_validate_a_justified_registration_that_turns_out_to_be_another_child(): void
    {
        $this->postJson('/api/campaign-registrations', $this->payload('Homónimo', []))->assertCreated();
        $this->postJson('/api/campaign-registrations', $this->payload('Homónimo', []))->assertConflict()
            ->assertJsonPath('data.0.registered_in_campaign', true);
        $second = $this->postJson('/api/campaign-registrations', $this->payload('Homónimo', []) + [
            'duplicate_resolution' => 'justified', 'duplicate_justification' => 'Son primos con el mismo nombre y fecha de nacimiento.',
        ])->assertCreated()->assertJsonPath('data.validation_status', 'observed')->json('data');

        $url = '/api/municipal-reviews/'.$second['id'];
        $match = $this->getJson($url)->assertOk()->assertJsonPath('data.matches.0.same_document', false)->json('data.matches.0.id');
        $this->postJson($url.'/decisions', ['decision' => 'validated'])->assertUnprocessable();
        $this->postJson($url.'/decisions', ['decision' => 'distinct', 'match_id' => $match, 'reason' => 'Documentos distintos verificados'])->assertOk();
        $this->postJson($url.'/decisions', ['decision' => 'validated'])->assertOk()->assertJsonPath('data.validation_status', 'validated');

        $this->assertNull(MunicipalRegistrationReview::blockReason(CampaignRegistration::query()->with('child')->findOrFail($second['id'])));
    }

    public function test_same_document_cannot_be_declared_distinct_nor_receive_a_second_gift(): void
    {
        $document = ['document_type' => 'rut', 'document_number' => '22.222.222-2'];
        $first = $this->postJson('/api/campaign-registrations', $this->payload('Mismo documento', $document))->assertCreated()->json('data');
        $second = $this->postJson('/api/campaign-registrations', $this->payload('Mismo documento', $document) + [
            'duplicate_resolution' => 'justified', 'duplicate_justification' => self::JUSTIFICATION,
        ])->assertCreated()->json('data');

        $url = '/api/municipal-reviews/'.$second['id'];
        $match = $this->getJson($url)->assertOk()->assertJsonPath('data.matches.0.same_document', true)->json('data.matches.0.id');
        $this->postJson($url.'/decisions', ['decision' => 'distinct', 'match_id' => $match, 'reason' => 'Se intenta declarar otro niño'])
            ->assertUnprocessable()->assertJsonValidationErrors('decision');
        $this->assertSame('observed', CampaignRegistration::query()->findOrFail($second['id'])->validation_status);

        // Aunque un dato antiguo hubiera quedado como "distinto", el documento ya premiado bloquea la segunda entrega.
        $link = DB::table('child_guardians')->where('child_id', $first['child']['id'])->first();
        DB::table('deliveries')->insert([
            'campaign_registration_id' => $first['id'], 'child_id' => $first['child']['id'], 'status' => 'entregada',
            'recipient_type' => 'apoderado', 'receiver_guardian_id' => $link->guardian_id, 'receiver_guardian_link_id' => $link->id,
            'recipient_name_snapshot' => 'Adulto sintético', 'delivered_by' => auth()->id(), 'delivered_at' => now(),
        ]);
        DB::table('municipal_registration_matches')->where('id', $match)->update(['resolution' => 'distinct']);
        CampaignRegistration::query()->whereKey($second['id'])->update(['validation_status' => 'validated']);

        $this->assertSame('El beneficiario ya recibió un regalo en esta campaña.',
            MunicipalRegistrationReview::blockReason(CampaignRegistration::query()->with('child')->findOrFail($second['id'])));
    }

    private function payload(string $name, array $document): array
    {
        return [
            'campaign_id' => $this->campaign->id, 'delivery_point_id' => $this->point->id,
            'child' => ['first_name' => $name, 'last_name' => 'Sintético M2', 'birth_date' => '2020-05-10', 'sex' => 'M', 'sector_id' => $this->point->sector_id] + $document,
            'guardian' => ['first_name' => 'Persona adulta', 'last_name' => 'Sintética', 'rut' => '11.111.111-1'],
            'relationship' => 'madre', 'authorized_to_collect' => true,
        ];
    }
}

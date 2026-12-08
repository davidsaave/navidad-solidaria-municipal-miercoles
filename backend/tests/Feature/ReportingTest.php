<?php

namespace Tests\Feature;

use App\Enums\CampaignStatus;
use App\Enums\PurchaseStatus;
use App\Enums\RegistrationStatus;
use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\CampaignRegistration;
use App\Models\Child;
use App\Models\DeliveryPoint;
use App\Models\Sector;
use App\Models\Supplier;
use App\Models\Toy;
use App\Models\ToyCategory;
use App\Models\User;
use App\Services\ChildGuardianService;
use App\Services\DeliveryService;
use App\Services\GuardianRegistrationService;
use App\Services\InventoryService;
use App\Services\MunicipalWorkbook;
use App\Services\PurchaseManagementService;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Phar;
use PharData;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportingTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private Campaign $campaign;

    private Campaign $other;

    private Sector $sector;

    private DeliveryPoint $point;

    private Toy $toy;

    private string $tag;

    protected function setUp(): void
    {
        parent::setUp();
        DB::selectOne("select set_config('TimeZone', 'UTC', true)");
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->seed(RolePermissionSeeder::class);
        $this->admin = $this->user(RoleNames::ADMINISTRATOR);
        $this->tag = 'C5-FICTICIO-'.bin2hex(random_bytes(3));
        [$a, $b] = array_values(array_diff(range(9800, 9899), Campaign::query()->pluck('year')->all()));
        foreach (['campaign' => $a, 'other' => $b] as $property => $year) {
            $this->{$property} = Campaign::query()->create([
                'name' => $this->tag.' '.$property, 'year' => $year,
                'starts_on' => '2026-12-01', 'status' => CampaignStatus::Open,
            ]);
        }
        $this->sector = Sector::query()->create(['code' => $this->tag, 'name' => $this->tag]);
        $this->point = DeliveryPoint::query()->create([
            'sector_id' => $this->sector->id, 'code' => $this->tag, 'name' => ' =1+1 '.$this->tag,
        ]);
        $category = ToyCategory::query()->create(['name' => $this->tag]);
        $this->toy = Toy::query()->create(['toy_category_id' => $category->id, 'sku' => $this->tag, 'name' => $this->tag]);
    }

    public function test_dashboard_aggregates_current_deliveries_reservations_and_shared_stock(): void
    {
        $this->actingAs($this->admin, 'web');
        $stockBefore = $this->getJson('/api/dashboard?campaign_id='.$this->campaign->id)->assertOk()->json('data.indicators.stock');
        $this->travelTo(now()->setDate(2026, 12, 2)->startOfDay());
        $pending = $this->registration($this->campaign, 1);
        $delivered = $this->registration($this->campaign, 2);
        $this->registration($this->other, 1);
        $inventory = app(InventoryService::class);
        $inventory->adjust($this->admin, $this->toy->id, $this->point->id, 3, 'Ajuste '.$this->tag);
        $inventory->setMinimum($this->admin, $this->toy->id, $this->point->id, 1);
        $emptyToy = Toy::query()->create(['toy_category_id' => $this->toy->toy_category_id, 'sku' => $this->tag.'-EMPTY', 'name' => $this->tag]);
        $inventory->setMinimum($this->admin, $emptyToy->id, $this->point->id, 1);
        foreach ([$pending, $delivered] as $registration) {
            $inventory->reserve($this->admin, $registration, $this->toy);
        }
        $guardian = app(GuardianRegistrationService::class)->create($this->admin, [
            'first_name' => $this->tag, 'last_name' => 'APODERADO-PRIVADO-C5', 'rut' => '11.111.111-1',
        ]);
        app(ChildGuardianService::class)->link($this->admin, $delivered->child, $guardian, [
            'relationship' => 'apoderado', 'authorized_to_collect' => true,
        ]);
        $delivery = app(DeliveryService::class);
        $voided = $delivery->deliver($this->admin, $delivered, $guardian)->delivery;
        $delivery->void($this->admin, $this->user(RoleNames::COORDINATOR), $voided, 'Reversión '.$this->tag);
        $delivery->deliver($this->admin, $delivered, $guardian);

        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->getJson('/api/dashboard?campaign_id='.$this->campaign->id)
                ->assertOk()
                ->assertJsonPath('data.indicators.enrolled', 2)
                ->assertJsonPath('data.indicators.assigned', 2)
                ->assertJsonPath('data.indicators.delivered', 1)
                ->assertJsonPath('data.indicators.pending', 1)
                ->assertJsonPath('data.indicators.progress', 50)
                ->assertJsonPath('data.indicators.stock.physical', $stockBefore['physical'] + 2)
                ->assertJsonPath('data.indicators.stock.reserved', $stockBefore['reserved'] + 1)
                ->assertJsonPath('data.indicators.stock.available', $stockBefore['available'] + 1)
                ->assertJsonPath('data.indicators.stock.low', $stockBefore['low'] + 1)
                ->assertJsonPath('data.indicators.stock.out', $stockBefore['out'] + 1)
                ->assertJsonPath('data.series.registrations_by_sector.0.value', 2)
                ->assertJsonPath('data.series.deliveries_by_point.0.value', 1)
                ->assertJsonPath('data.series.toys_by_age.0.label', 6)
                ->assertJsonPath('data.series.toys_by_age.0.value', 2)
                ->assertJsonPath('data.series.deliveries_by_date.0.label', '2026-12-02')
                ->assertJsonFragment(['label' => 'anulada', 'value' => 1])
                ->assertDontSee('APODERADO-PRIVADO-C5');
            $this->assertLessThanOrEqual(20, count(DB::getQueryLog()));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $filters = ['campaign_id' => $this->campaign->id, 'point_id' => $this->point->id];
        $this->report('deliveries', $filters + ['status' => 'anulada'])->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $voided->id);
        $this->report('assignments', $filters + ['status' => 'reservado'])->assertJsonPath('total', 1)->assertJsonPath('data.0.registration_id', $pending->id);
        $this->report('movements', $filters + ['status' => 'reversion_entrega'])->assertJsonPath('total', 1)->assertJsonPath('data.0.physical_delta', 1);
        $this->report('movements', ['point_id' => $this->point->id, 'status' => 'ajuste'])->assertJsonPath('total', 1);
        $this->report('inventory', ['point_id' => $this->point->id, 'status' => 'bajo'])->assertJsonPath('total', 1)->assertJsonPath('data.0.available', 1);
        $this->getJson('/api/dashboard?campaign_id='.$this->other->id)->assertOk()
            ->assertJsonPath('data.indicators.enrolled', 1)->assertJsonPath('data.indicators.assigned', 0);
    }

    public function test_report_filters_pagination_exports_and_audit_use_the_same_projection(): void
    {
        $this->actingAs($this->admin, 'web');
        $first = $this->registration($this->campaign, 1);
        $second = $this->registration($this->campaign, 2);
        $this->registration($this->other, 1);
        $filters = [
            'campaign_id' => $this->campaign->id, 'sector_id' => $this->sector->id, 'point_id' => $this->point->id,
            'from' => '2026-11-23', 'to' => '2026-11-23', 'status' => 'registrado',
        ];
        DB::selectOne("select set_config('TimeZone', 'America/Mexico_City', true)");
        $page = $this->report('registrations', $filters + ['per_page' => 1, 'page' => 2])
            ->assertJsonPath('total', 2)->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.0.date', '2026-11-23 02:03:04')
            ->assertJsonMissingPath('data.0.child_id')->assertJsonMissingPath('data.0.code')
            ->assertDontSee('MENOR-PRIVADO-C5')->json('data.0');
        $this->assertSame(['id', 'date', 'sector', 'point', 'status', 'age_group', 'sex', 'document_type', 'validation_status'], array_keys($page));
        $this->getJson('/api/reports/registrations?'.http_build_query(array_replace($filters, ['to' => '2026-11-22'])))
            ->assertUnprocessable()->assertJsonValidationErrors('to');

        $endpoint = '/api/reports/registrations/export';
        $injected = ['actor_user_id' => 0, 'row_count' => 500, 'user_id' => 1, 'columns' => ['rut']];
        $csv = $this->postJson($endpoint, $filters + $injected + ['format' => 'csv', 'per_page' => 1])
            ->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="registrations.csv"')
            ->getContent();
        $lines = explode("\n", trim($csv));
        $this->assertCount(3, $lines);
        $this->assertSame((string) $second->id, str_getcsv($lines[1], escape: '')[0]);
        $this->assertSame("'".$this->point->name, str_getcsv($lines[1], escape: '')[3]);
        $this->assertStringNotContainsString('MENOR-PRIVADO-C5', $csv);
        $this->assertStringNotContainsString('rut', $csv);
        $this->assertSame('registrado', $first->fresh()->status->value);

        $payload = $this->postJson($endpoint, $filters + ['format' => 'xlsx'])
            ->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->streamedContent();
        $file = sys_get_temp_dir().DIRECTORY_SEPARATOR.$this->tag.'.zip';
        file_put_contents($file, $payload);
        try {
            $archive = new PharData($file);
            $this->assertNotFalse(simplexml_load_string($archive['xl/workbook.xml']->getContent()));
            $worksheet = $archive['xl/worksheets/sheet1.xml']->getContent();
            $xml = simplexml_load_string($worksheet);
            $this->assertCount(3, $xml->sheetData->row);
            $this->assertSame('2', (string) $xml->sheetData->row[1]['r']);
            $this->assertSame('D2', (string) $xml->sheetData->row[1]->c[3]['r']);
            $this->assertSame('inlineStr', (string) $xml->sheetData->row[1]->c[3]['t']);
            $this->assertSame($this->point->name, (string) $xml->sheetData->row[1]->c[3]->is->t);
            $this->assertStringNotContainsString('<f>', $worksheet);
            $this->assertStringNotContainsString('MENOR-PRIVADO-C5', $worksheet);
        } finally {
            unset($archive);
            Phar::unlinkArchive($file);
        }

        $logs = ActivityLog::query()->where('event', 'report.exported')->where('subject_id', $this->campaign->id)->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame($this->admin->id, $logs[0]->actor_user_id);
        $this->assertEquals(['report' => 'registrations', 'format' => 'csv', 'row_count' => 2], $logs[0]->metadata);
        $this->assertEquals(['report' => 'registrations', 'format' => 'xlsx', 'row_count' => 2, 'filters' => $filters, 'result' => 'generated'], $logs[1]->metadata);
    }

    public function test_detailed_xlsx_exports_all_volume_boundaries_in_stable_order(): void
    {
        $this->actingAs($this->admin, 'web');
        DB::statement(
            "with fixtures as (
                insert into children (first_name, last_name, birth_date, sector_id, created_by)
                select ?, n::text, date '2020-01-01', ?, ? from generate_series(1, 13500) as n
                returning id, last_name
            )
            insert into campaign_registrations (campaign_id, child_id, delivery_point_id, created_by, sequence_number, code, registered_at)
            select ?, id, ?, ?, last_name::integer, ? || lpad(last_name, 6, '0'), timestamptz '2026-11-20 00:00:00Z' +
                (case when last_name::integer = 1 then 1 when last_name::integer <= 9999 then 2
                      when last_name::integer = 10000 then 3 when last_name::integer = 10001 then 4 else 5 end) * interval '1 day'
            from fixtures",
            [$this->tag, $this->sector->id, $this->admin->id, $this->campaign->id, $this->point->id,
                $this->admin->id, 'NAV-'.$this->campaign->year.'-'],
        );

        $url = '/api/reports/registrations/export';
        $filters = ['campaign_id' => $this->campaign->id];
        $this->postJson($url, $filters + ['format' => 'csv'])->assertUnprocessable()->assertJsonValidationErrors('export');
        $csv = $this->postJson($url, $filters + ['format' => 'csv', 'to' => '2026-11-23'])->assertOk()->getContent();
        $this->assertSame(10001, substr_count($csv, "\n"));

        foreach ([20 => 0, 21 => 1, 22 => 9999, 23 => 10000, 24 => 10001, 25 => 13500] as $day => $count) {
            $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.$this->tag.'-'.$day.'.zip';
            memory_reset_peak_usage();
            $start = hrtime(true);
            DB::enableQueryLog();
            DB::flushQueryLog();
            try {
                $payload = $this->postJson($url, $filters + ['format' => 'xlsx', 'to' => '2026-11-'.$day])
                    ->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->streamedContent();
                $metrics = [round((hrtime(true) - $start) / 1e6, 1), strlen($payload), count(DB::getQueryLog()), memory_get_peak_usage(true)];
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
            file_put_contents($path, $payload);
            try {
                $archive = new PharData($path);
                $sheet = $archive['xl/worksheets/sheet1.xml']->getContent();
                $meta = simplexml_load_string($archive['xl/worksheets/sheet2.xml']->getContent());
                $this->assertSame((string) $count, (string) $meta->sheetData->row[4]->c[1]->v);
                $this->assertStringNotContainsString('<f>', $sheet);
                $this->assertStringNotContainsString($this->tag.'-PRIVADO', $sheet);
                preg_match_all('/<c r="A\d+"(?: t="inlineStr"><is><t xml:space="preserve">|><v>)(\d+)/', $sheet, $matches);
                $expected = CampaignRegistration::query()->where('campaign_id', $this->campaign->id)
                    ->where('registered_at', '<', now()->setDate(2026, 11, $day)->startOfDay()->addDay())
                    ->orderByDesc('id')->pluck('id')->map(fn ($id) => (string) $id)->all();
                $this->assertCount($count, $expected);
                $this->assertSame($expected, $matches[1]);
                if (($results = getenv('E36_SYNTHETIC_OUTPUT')) && is_dir($results)) {
                    file_put_contents($results.DIRECTORY_SEPARATOR.'volumen-'.$count.'.xlsx', $payload);
                    file_put_contents($results.DIRECTORY_SEPARATOR.'metricas.jsonl', json_encode([$count, ...$metrics]).PHP_EOL, FILE_APPEND);
                }
            } finally {
                unset($archive);
                Phar::unlinkArchive($path);
            }
        }

        $started = hrtime(true);
        $payload = $this->postJson('/api/municipal-accountability/export', $filters)->assertOk()->streamedContent();
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.$this->tag.'-rendicion-volumen.zip';
        file_put_contents($path, $payload);
        try {
            $archive = new PharData($path);
            $sheet = $archive['xl/worksheets/sheet2.xml']->getContent();
            $this->assertSame(13501, substr_count($sheet, '<row '));
            $this->assertStringNotContainsString('<f>', $sheet);
            if (($results = getenv('E36_SYNTHETIC_OUTPUT')) && is_dir($results)) {
                file_put_contents($results.DIRECTORY_SEPARATOR.'rendicion-13500.xlsx', $payload);
                file_put_contents($results.DIRECTORY_SEPARATOR.'rendicion-metricas.json', json_encode([
                    'milliseconds' => round((hrtime(true) - $started) / 1e6, 1), 'bytes' => strlen($payload),
                ]));
            }
        } finally {
            unset($archive);
            Phar::unlinkArchive($path);
        }
    }

    public function test_workbook_releases_named_archive_and_generation_lock_on_failure(): void
    {
        $book = app(MunicipalWorkbook::class);
        $archive = null;
        try {
            $book->download('sintetico.xlsx', function (string $path) use (&$archive): void {
                $archive = $path;
                throw new \RuntimeException('Error sintético');
            });
            $this->fail('La generación debe fallar.');
        } catch (\RuntimeException $error) {
            $this->assertSame('Error sintético', $error->getMessage());
        }
        $this->assertNotNull($archive);
        $this->assertFileDoesNotExist($archive);
        $lock = fopen(storage_path('app/private/municipal-workbook.lock'), 'c');
        try {
            $this->assertTrue(flock($lock, LOCK_EX | LOCK_NB));
        } finally {
            fclose($lock);
        }
    }

    public function test_municipal_accountability_reports_inventory_differences_and_generates_private_workbook(): void
    {
        $this->actingAs($this->admin, 'web');
        $filters = ['campaign_id' => $this->campaign->id];
        $url = '/api/municipal-accountability';
        $this->getJson($url.'?'.http_build_query($filters))->assertOk()->assertJsonPath('data.totals.registered', 0);
        $inventory = app(InventoryService::class);
        $inventory->receiveCentral($this->admin, $this->toy, 10);
        $inventory->distribute($this->admin, $this->toy, $this->point->id, 4);
        $entry = $this->registration($this->campaign, 1);
        $entry->update(['validation_status' => 'validated']);
        $inventory->reserve($this->admin, $entry, $this->toy);
        $this->getJson($url.'?'.http_build_query($filters))->assertOk()
            ->assertJsonPath('data.totals.validated', 1)
            ->assertJsonPath('data.inventory.physical', 10)
            ->assertJsonPath('data.inventory.reserved', 1)
            ->assertJsonPath('data.reconciliation.physical_difference', 0)
            ->assertJsonPath('data.reconciliation.inconsistent_lines', 0);
        DB::table('inventory_balances')->where('toy_id', $this->toy->id)->where('delivery_point_id', $this->point->id)
            ->increment('on_hand_quantity', 1);
        $this->getJson($url.'?'.http_build_query($filters))->assertOk()
            ->assertJsonPath('data.reconciliation.physical_difference', 1)
            ->assertJsonPath('data.reconciliation.inconsistent_lines', 1);

        $payload = $this->postJson($url.'/export', $filters)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->streamedContent();
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.$this->tag.'-rendicion.zip';
        file_put_contents($path, $payload);
        try {
            $archive = new PharData($path);
            $workbook = simplexml_load_string($archive['xl/workbook.xml']->getContent());
            $this->assertCount(15, $workbook->sheets->sheet);
            $sheet = $archive['xl/worksheets/sheet2.xml']->getContent();
            $this->assertStringContainsString($entry->code, $sheet);
            $this->assertStringContainsString(' =1+1 ', $sheet);
            $this->assertStringNotContainsString('<f>', $sheet);
            $this->assertStringNotContainsString('MENOR-PRIVADO-C5', $sheet);
            if (($results = getenv('E36_SYNTHETIC_OUTPUT')) && is_dir($results)) {
                file_put_contents($results.DIRECTORY_SEPARATOR.'rendicion-sintetica.xlsx', $payload);
            }
        } finally {
            unset($archive);
            Phar::unlinkArchive($path);
        }
        $this->assertSame(CampaignStatus::Open, $this->campaign->fresh()->status);
        $this->assertDatabaseHas('inventory_balances', ['toy_id' => $this->toy->id, 'delivery_point_id' => $this->point->id, 'on_hand_quantity' => 5]);
    }

    public function test_purchase_and_receipt_reports_preserve_rounded_unit_prices_and_campaign_scope(): void
    {
        $this->actingAs($this->admin, 'web');
        $this->travelTo(now()->setDate(2026, 11, 23)->startOfDay());
        $supplier = Supplier::query()->create(['legal_name' => $this->tag.' proveedor']);
        $service = app(PurchaseManagementService::class);
        $data = [
            'campaign_id' => $this->campaign->id, 'supplier_id' => $supplier->id, 'ordered_on' => '2026-11-23',
            'items' => [
                ['toy_id' => $this->toy->id, 'ordered_quantity' => 3, 'price_basis' => 'gross', 'unit_price_clp' => 16],
            ],
        ];
        $purchase = $service->save($this->admin, null, $data);
        $service->transition($this->admin, $purchase, PurchaseStatus::Ordered);
        $receipt = $service->receive($this->admin, $purchase, [
            'delivery_point_id' => $this->point->id, 'document_reference' => $this->tag,
            'items' => [['purchase_item_id' => $purchase->items()->firstOrFail()->id, 'quantity' => 2]],
        ]);
        $cancelled = $service->save($this->admin, null, $data);
        $service->transition($this->admin, $cancelled, PurchaseStatus::Cancelled);
        $service->save($this->admin, null, array_replace($data, ['campaign_id' => $this->other->id]));

        $filters = ['campaign_id' => $this->campaign->id];
        foreach (['purchases', 'receipts', 'costs'] as $report) {
            $this->getJson('/api/reports/'.$report.'?'.http_build_query($filters))->assertNotFound();
            $this->postJson('/api/reports/'.$report.'/export', $filters + ['format' => 'csv'])->assertNotFound();
        }
        $this->assertSame(1, $purchase->receipts()->count());
        $this->assertSame($receipt->id, $purchase->receipts()->sole()->id);
        $this->getJson('/api/dashboard?'.http_build_query($filters))->assertOk()
            ->assertJsonMissingPath('data.indicators.purchases')->assertJsonMissingPath('data.indicators.cost');
    }

    #[DataProvider('actors')]
    public function test_reporting_permission_matrix(?string $role, int $status, bool $active = true): void
    {
        if ($role !== null) {
            $this->actingAs($this->user($role, $active), 'web');
        }
        $query = '?campaign_id='.$this->campaign->id;
        $this->getJson('/api/dashboard'.$query)->assertStatus($role === RoleNames::COORDINATOR ? 403 : $status);
        $this->getJson('/api/reports')->assertStatus($status);
        $accountabilityStatus = $role === RoleNames::COORDINATOR ? 403 : $status;
        $this->getJson('/api/municipal-accountability'.$query)->assertStatus($accountabilityStatus);
        if ($accountabilityStatus !== 200) {
            $this->postJson('/api/municipal-accountability/export', ['campaign_id' => $this->campaign->id])->assertStatus($accountabilityStatus);
        }
        $retiredStatus = $status === 200 ? 404 : $status;
        $this->getJson('/api/reports/costs'.$query)->assertStatus($retiredStatus);
        $this->postJson('/api/reports/costs/export', ['format' => 'csv', 'campaign_id' => $this->campaign->id])->assertStatus($retiredStatus);
    }

    public static function actors(): array
    {
        return [
            'administrador' => [RoleNames::ADMINISTRATOR, 200],
            'coordinador' => [RoleNames::COORDINATOR, 200],
            'encargado' => [RoleNames::MANAGER, 403],
            'entregador' => [RoleNames::DELIVERER, 403],
            'sin sesión' => [null, 401],
            'cuenta inactiva' => [RoleNames::ADMINISTRATOR, 401, false],
        ];
    }

    public function test_reporting_permission_alone_does_not_grant_global_delivery_or_cost_access(): void
    {
        $user = $this->user(RoleNames::DELIVERER);
        $user->givePermissionTo(['reports.view', 'campaigns.view']);
        $this->actingAs($user, 'web');
        $this->getJson('/api/reports')->assertForbidden();
        $query = '?campaign_id='.$this->campaign->id;
        $this->getJson('/api/reports/deliveries'.$query)->assertForbidden();
        $this->getJson('/api/reports/costs'.$query)->assertForbidden();
        $this->postJson('/api/reports/deliveries/export', ['format' => 'xlsx', 'campaign_id' => $this->campaign->id])->assertForbidden();
    }

    private function report(string $report, array $filters)
    {
        return $this->getJson('/api/reports/'.$report.'?'.http_build_query($filters))->assertOk();
    }

    private function user(string $role, bool $active = true): User
    {
        return User::factory()->create(['is_active' => $active])->assignRole($role);
    }

    private function registration(Campaign $campaign, int $sequence): CampaignRegistration
    {
        $child = Child::query()->create([
            'first_name' => 'MENOR-PRIVADO-C5', 'last_name' => $this->tag, 'birth_date' => '2020-01-01',
            'sector_id' => $this->sector->id, 'status' => 'active', 'duplicate_review_status' => 'no_aplica',
            'created_by' => $this->admin->id,
        ]);

        return CampaignRegistration::query()->create([
            'campaign_id' => $campaign->id, 'child_id' => $child->id, 'delivery_point_id' => $this->point->id,
            'sequence_number' => $sequence, 'code' => sprintf('NAV-%d-%06d', $campaign->year, $sequence),
            'status' => RegistrationStatus::Registered, 'registered_at' => '2026-11-23 02:03:04',
            'created_by' => $this->admin->id,
        ]);
    }
}

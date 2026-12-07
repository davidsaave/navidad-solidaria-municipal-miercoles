<?php

use App\Models\Campaign;
use App\Models\CampaignRegistration;
use App\Models\Child;
use App\Models\DeliveryAuthorization;
use App\Models\DeliveryPoint;
use App\Models\Guardian;
use App\Models\InventoryBalance;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReceiptItem;
use App\Models\Toy;
use App\Models\ToyAssignment;
use App\Models\User;
use App\Services\CampaignRegistrationService;
use App\Services\DeliveryAuthorizationService;
use App\Services\DeliveryService;
use App\Services\InventoryService;
use App\Services\PurchaseManagementService;
use App\Services\PurchaseReceivingService;
use App\Support\PickupQr;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$mode = $argv[1] ?? '';
$firstId = (int) ($argv[2] ?? 0);
$secondId = (int) ($argv[3] ?? 0);
$barrier = $argv[4] ?? '';
$extra = $argv[5] ?? null;
$recipientRut = $argv[6] ?? '12.345.678-5';

$configuration = config('database.connections.pgsql');
[$database, $username, $port] = match ($configuration['database']) {
    'e1_disposable' => ['e1_disposable', 'e1_test', 56549],
    'navidad_solidaria_disposable_test' => ['navidad_solidaria_disposable_test', 'navidad_solidaria_test', 55432],
    default => ['navidad_solidaria_test', 'navidad_solidaria_test', 5432],
};
if (config('database.default') !== 'pgsql' || $configuration['host'] !== '127.0.0.1'
    || $configuration['database'] !== $database || $configuration['username'] !== $username || (int) $configuration['port'] !== $port
    || ! empty($configuration['url']) || isset($configuration['read']) || isset($configuration['write'])) {
    fwrite(STDERR, "Unsafe worker database configuration\n");
    exit(90);
}
$connection = DB::connection();
$identity = $connection->selectOne('SELECT current_database() AS database, current_user AS username, inet_server_addr() AS address, inet_server_port() AS port');
if ($identity->database !== $database || $identity->username !== $username
    || $identity->address !== '127.0.0.1' || (int) $identity->port !== $port
    || config('database.default') !== 'pgsql' || config('database.connections.pgsql.url')) {
    fwrite(STDERR, "Unsafe worker connection target\n");
    exit(90);
}

$deadline = microtime(true) + 20;
touch($barrier.'.'.getmypid());
while (! is_file($barrier) && microtime(true) < $deadline) {
    usleep(1000);
}
if (! is_file($barrier)) {
    fwrite(STDERR, "Concurrency barrier timed out\n");
    exit(91);
}

try {
    $actor = User::query()->findOrFail($firstId);
    $outcome = match ($mode) {
        'register' => (function () use ($actor, $secondId, $extra, $recipientRut): string {
            $entry = app(CampaignRegistrationService::class)->register($actor, Campaign::query()->findOrFail((int) $extra),
                Child::query()->findOrFail($secondId), DeliveryPoint::query()->findOrFail((int) $recipientRut));

            return 'registered:'.$entry->id;
        })(),
        'adjust' => (function () use ($actor, $secondId): string {
            $balance = InventoryBalance::query()->findOrFail($secondId);

            return DB::transaction(function () use ($actor, $balance): string {
                $movement = app(InventoryService::class)->adjust($actor, $balance->toy_id, $balance->delivery_point_id, -1, 'Salida concurrente');
                usleep(250000);

                return 'adjusted:'.$movement->id;
            });
        })(),
        'reserve' => (function () use ($actor, $secondId): string {
            $registration = CampaignRegistration::query()->findOrFail($secondId);
            $toy = Toy::query()->whereHas('inventoryBalances', fn ($query) => $query->where('delivery_point_id', $registration->delivery_point_id))->firstOrFail();
            DB::beginTransaction();
            InventoryBalance::query()->where('toy_id', $toy->id)->where('delivery_point_id', $registration->delivery_point_id)->lockForUpdate()->firstOrFail();
            $result = app(InventoryService::class)->reserve($actor, $registration, $toy, 1);
            usleep(250000);
            DB::commit();

            return 'reserved:'.$result->id;
        })(),
        'cancel' => (function () use ($actor, $secondId): string {
            $assignment = ToyAssignment::query()->findOrFail($secondId);
            DB::beginTransaction();
            CampaignRegistration::query()->whereKey($assignment->campaign_registration_id)->lockForUpdate()->firstOrFail();
            $result = app(InventoryService::class)->cancelReservation($actor, $assignment, 'Concurrency cancellation');
            usleep(250000);
            DB::commit();

            return 'cancelled:'.$result->id;
        })(),
        'issue' => (function () use ($actor, $secondId): string {
            $registration = CampaignRegistration::query()->findOrFail($secondId);
            $guardian = Guardian::query()->whereHas('children', fn ($query) => $query->whereKey($registration->child_id))->firstOrFail();
            DB::beginTransaction();
            CampaignRegistration::query()->whereKey($registration->id)->lockForUpdate()->firstOrFail();
            $result = app(DeliveryAuthorizationService::class)->issueCode($actor, $registration, $guardian, 'Concurrent recipient', '12.345.678-5');
            usleep(250000);
            DB::commit();

            return 'issued:'.$result['authorization']->id;
        })(),
        'consume' => (function () use ($actor, $secondId, $extra, $recipientRut): string {
            $authorization = DeliveryAuthorization::query()->findOrFail($secondId);
            $registration = CampaignRegistration::query()->findOrFail($authorization->campaign_registration_id);
            Storage::persistentFake('local');
            $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/bV8AAAAASUVORK5CYII=', true);
            $signature = UploadedFile::fake()->createWithContent('signature.png', $bytes);
            $receipt = app(DeliveryService::class)->deliver($actor, $registration, $authorization, $signature, $extra, $recipientRut);

            return 'consumed:'.$receipt->id;
        })(),
        'guardian-delivery' => (function () use ($secondId, $extra, $recipientRut): string {
            [$operatorId, $lookupMode] = explode(':', $extra, 2);
            $operator = User::query()->findOrFail((int) $operatorId);
            $entry = CampaignRegistration::query()->findOrFail($secondId);
            $reference = $lookupMode === 'qr' ? PickupQr::resolve(PickupQr::issue($entry))['registration'] : $entry->id;
            $registration = CampaignRegistration::query()->where('delivery_point_id', $operator->delivery_point_id)->findOrFail($reference);
            $guardian = $registration->child->currentGuardians()->firstOrFail();
            Storage::persistentFake('local');
            $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAwAAAAMCAYAAABWdVznAAAAXklEQVR4AZXBWw2AQAxFwcM1USX1UMn1UCVVAXxAQja8dmZZd0wQk8TBwvlDHDoLC+eLuOgsLJw3YtBZWDhPxI3OwsK5Ix50FhbOSLzoLCycK/Ghs7BwTuKHzuIkJm0jRRwU4VczAQAAAABJRU5ErkJggg==', true);
            $signature = UploadedFile::fake()->createWithContent('firma.png', $bytes);
            $receipt = app(DeliveryService::class)->deliver($operator, $registration, $guardian, $signature, null, $recipientRut);

            return 'delivered:'.$receipt->id;
        })(),
        'receive' => (function () use ($actor, $secondId): string {
            $receiptItem = PurchaseReceiptItem::query()->findOrFail($secondId);
            DB::beginTransaction();
            Purchase::query()->whereKey($receiptItem->purchase_id)->lockForUpdate()->firstOrFail();
            $result = app(PurchaseReceivingService::class)->post($actor, $receiptItem);
            usleep(250000);
            DB::commit();

            return 'received:'.$result->id;
        })(),
        'register-receipt' => (function () use ($actor, $secondId, $extra): string {
            $item = PurchaseItem::query()->findOrFail($secondId);
            $purchase = $item->purchase()->firstOrFail();
            $balance = InventoryBalance::query()->where('toy_id', $item->toy_id)->firstOrFail();

            return DB::transaction(function () use ($actor, $item, $purchase, $balance, $extra): string {
                $receipt = app(PurchaseManagementService::class)->receive($actor, $purchase, [
                    'delivery_point_id' => $balance->delivery_point_id,
                    'document_reference' => $extra,
                    'items' => [['purchase_item_id' => $item->id, 'quantity' => 2]],
                ]);
                usleep(250000);

                return 'received:'.$receipt->id;
            });
        })(),
        default => throw new RuntimeException('Unknown worker mode'),
    };

    fwrite(STDOUT, $outcome."\n");
} catch (ValidationException|ConflictHttpException $exception) {
    DB::rollBack();
    fwrite(STDOUT, "rejected\n");
} catch (Throwable $exception) {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage()."\n");
    exit(1);
}

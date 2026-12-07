<?php

use App\Models\Campaign;
use App\Models\CampaignRegistration;
use App\Models\Child;
use App\Models\DeliveryPoint;
use App\Models\RegistrationRejectionRequest;
use App\Models\Sector;
use App\Models\User;
use App\Services\RegistrationRejectionService;
use App\Support\PermissionCatalog;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\Process;

$backend = dirname(__DIR__, 2);
require $backend.'/vendor/autoload.php';
$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function check(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

$config = config('database.connections.pgsql');
check($app->environment('testing') && ! $app->configurationIsCached()
    && config('database.default') === 'pgsql' && $config['host'] === '127.0.0.1'
    && $config['database'] === 'navidad_d54_race' && (int) $config['port'] === 56474
    && $config['username'] === 'navidad_d54_runner' && empty($config['url']), 'Configuración de carrera inesperada.');
$identity = DB::scalar("select concat_ws('|',(select system_identifier from pg_control_system()),host(inet_server_addr()),inet_server_port(),current_database(),session_user,current_user,current_setting('listen_addresses'),replace(current_setting('data_directory'),chr(92),'/'),current_setting('server_version_num')::int/10000)");
$clusterId = getenv('D54_CLUSTER_ID');
$directory = getenv('D54_CLUSTER_DIRECTORY');
check(is_string($clusterId) && preg_match('/^\d{19}$/', $clusterId) === 1 && is_string($directory) && $directory !== ''
    && $identity === $clusterId.'|127.0.0.1|56474|navidad_d54_race|navidad_d54_runner|navidad_d54_runner|127.0.0.1|'.$directory.'|17',
    'Identidad SQL de carrera inesperada.');

if (isset($argv[1])) {
    [$file, $mode, $actorId, $recordId, $barrier, $position] = $argv;
    $actor = User::query()->findOrFail($actorId);
    $service = app(RegistrationRejectionService::class);
    touch($barrier.'.'.$position);
    $end = microtime(true) + 15;
    while (! is_file($barrier) && microtime(true) < $end) {
        usleep(1000);
    }
    check(is_file($barrier), 'Barrera de carrera vencida.');
    try {
        if ($mode === 'submit') {
            $service->submit($actor, CampaignRegistration::query()->findOrFail($recordId)->code, 'Motivo sintético concurrente');
        } else {
            $service->resolve($actor, RegistrationRejectionRequest::query()->findOrFail($recordId), $mode, 'Decisión sintética concurrente');
        }
        echo "confirmed\n";
    } catch (HttpExceptionInterface $error) {
        if ($error->getStatusCode() !== 409) {
            throw $error;
        }
        echo "conflict\n";
    }
    exit;
}

function race(array $operations): void
{
    $barrier = sys_get_temp_dir().DIRECTORY_SEPARATOR.'d54-barrier-'.bin2hex(random_bytes(16));
    $processes = [];
    try {
        foreach ($operations as $index => [$mode, $actor, $record]) {
            $process = new Process([PHP_BINARY, __FILE__, $mode, (string) $actor, (string) $record, $barrier, (string) $index]);
            $process->setTimeout(24);
            $process->start();
            $processes[] = $process;
        }
        $deadline = microtime(true) + 12;
        while ((! is_file($barrier.'.0') || ! is_file($barrier.'.1')) && microtime(true) < $deadline) {
            usleep(1000);
        }
        check(is_file($barrier.'.0') && is_file($barrier.'.1'), 'Los dos procesos deben llegar al inicio de la carrera.');
        touch($barrier);
        $results = [];
        foreach ($processes as $process) {
            $process->wait();
            check($process->isSuccessful(), 'El proceso de carrera terminó con error.');
            $results[] = trim($process->getOutput());
        }
        sort($results);
        check($results === ['confirmed', 'conflict'], 'Solo una operación puede confirmarse.');
    } finally {
        foreach ($processes as $process) {
            if ($process->isRunning()) {
                $process->stop();
            }
        }
        foreach ([$barrier, $barrier.'.0', $barrier.'.1'] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
}

check(User::query()->doesntExist() && CampaignRegistration::query()->doesntExist(), 'Se requiere una base de carrera vacía.');
app(RolePermissionSeeder::class)->run();
$owner = User::factory()->create();
$owner->givePermissionTo(PermissionCatalog::REQUEST_REJECTION);
$first = User::factory()->create();
$first->assignRole(RoleNames::ADMINISTRATOR);
$second = User::factory()->create();
$second->assignRole(RoleNames::ADMINISTRATOR);
$sector = Sector::query()->create(['code' => 'D54-RACE', 'name' => 'Sector sintético']);
$point = DeliveryPoint::query()->create(['code' => 'D54-RACE', 'name' => 'Punto sintético', 'sector_id' => $sector->id, 'is_active' => true]);
$campaign = Campaign::query()->create(['name' => 'Campaña sintética', 'year' => 2026, 'status' => 'open', 'starts_on' => '2026-11-26']);
$child = Child::query()->create(['first_name' => 'Niña', 'last_name' => 'Sintética', 'birth_date' => '2020-01-01', 'sector_id' => $sector->id, 'created_by' => $owner->id]);
$registration = CampaignRegistration::query()->create([
    'campaign_id' => $campaign->id, 'child_id' => $child->id, 'delivery_point_id' => $point->id, 'sequence_number' => 1,
    'code' => 'NAV-D54-RACE', 'status' => 'registrado', 'registered_at' => now(), 'created_by' => $owner->id,
]);

race([['submit', $owner->id, $registration->id], ['submit', $owner->id, $registration->id]]);
$request = RegistrationRejectionRequest::query()->sole();
check($request->status === 'pendiente', 'Debe quedar exactamente una solicitud pendiente.');
echo "Solicitudes simultáneas: una confirmada y un conflicto.\n";

race([['aprobada', $first->id, $request->id], ['denegada', $second->id, $request->id]]);
check(in_array($request->refresh()->status, ['aprobada', 'denegada'], true)
    && RegistrationRejectionRequest::query()->count() === 1
    && DB::table('activity_logs')->where('event', 'like', 'registration_rejection.%')->count() === 2
    && $registration->refresh()->status->value === 'registrado'
    && DB::table('inventory_movements')->doesntExist(), 'Estado final de carrera inválido.');
echo "Decisiones simultáneas: una confirmada y un conflicto; inscripción e inventario intactos.\n";

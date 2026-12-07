<?php

namespace App\Console\Commands;

use App\Services\InstitutionalAuthorization;
use App\Services\InstitutionalConsumptionJournal;
use App\Support\RoleNames;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Spatie\Permission\Models\Role;
use Throwable;

class ReconcileInstitutionalAuthorizations extends Command
{
    protected $signature = 'app:admin:reconcile-authorizations';

    protected $description = 'Conciliar el registro institucional independiente con PostgreSQL';

    public function handle(InstitutionalAuthorization $authorization, InstitutionalConsumptionJournal $journal): int
    {
        try {
            $report = DB::transaction(function () use ($authorization, $journal): array {
                Role::query()->where('name', RoleNames::ADMINISTRATOR)->where('guard_name', 'web')->lockForUpdate()->firstOrFail();
                $scope = $authorization->ledgerScope();
                $installation = DB::table('administration_installation')->where('singleton', true)->first();
                if ($installation?->installation_id !== $scope['installation_id'] || $installation->environment !== app()->environment()) {
                    throw new InvalidArgumentException('Destino sin aprovisionamiento institucional válido.');
                }

                $rows = DB::table('institutional_admin_authorizations')->get(['id', 'operation', 'payload_sha256']);

                return $journal->reconcile($scope, $rows);
            });
            $this->table(['Expediente', 'Estado'], collect($report)->map(fn ($state, $id) => [$id, $state])->values()->all());

            return in_array('inconsistent', $report, true) || in_array('reserved_without_commit', $report, true)
                ? self::FAILURE : self::SUCCESS;
        } catch (Throwable) {
            $this->error('No fue posible verificar el registro independiente y PostgreSQL.');

            return self::FAILURE;
        }
    }
}

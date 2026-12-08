<?php

namespace Database\Seeders;

use App\Enums\RegistrationStatus;
use App\Models\Campaign;
use App\Models\CampaignRegistration;
use App\Models\Child;
use App\Models\DeliveryPoint;
use App\Models\Sector;
use App\Models\User;
use App\Services\GuardianRegistrationService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * CR-09: carga campañas históricas sintéticas para demostrar la proyección de compras.
 * Solo funciona contra una base local; todos los nombres son ficticios y no hay datos de personas reales.
 * Uso: php artisan db:seed --class=HistoricalCampaignSeeder (con la conexión apuntando a la base local).
 */
class HistoricalCampaignSeeder extends Seeder
{
    private const YEARS = [2021 => 90, 2022 => 105, 2023 => 120];

    private const TERRITORIES = [['HIST-A', 'Territorio histórico A', 0.45, 0.82], ['HIST-B', 'Territorio histórico B', 0.35, 0.9], ['HIST-C', 'Territorio histórico C', 0.2, 0.7]];

    public function run(): void
    {
        $host = (string) config('database.connections.'.config('database.default').'.host');
        if (! in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            throw new RuntimeException('Los datos históricos sintéticos solo se cargan en una base local.');
        }
        $admin = User::query()->role('Administrador')->orderBy('id')->first()
            ?? throw new RuntimeException('Se necesita un usuario Administrador para registrar los datos.');
        $guardians = app(GuardianRegistrationService::class);
        $guardian = $guardians->findByRut('22.222.222-2')
            ?? $guardians->create($admin, ['first_name' => 'Adulto', 'last_name' => 'Histórico sintético', 'rut' => '22.222.222-2']);

        mt_srand(2026);
        DB::transaction(function () use ($admin, $guardian): void {
            $points = collect(self::TERRITORIES)->map(function (array $territory): array {
                [$code, $name, $share, $rate] = $territory;
                $sector = Sector::query()->firstOrCreate(['code' => $code], ['name' => $name]);
                $point = DeliveryPoint::query()->firstOrCreate(['code' => $code.'-P'], ['name' => 'Punto '.$name, 'sector_id' => $sector->id]);

                return compact('sector', 'point', 'share', 'rate');
            });
            $sequence = 0;
            foreach (self::YEARS as $year => $total) {
                // Si ya existe una campaña real de ese año, se respeta y no se agregan datos sintéticos.
                if (Campaign::query()->where('year', $year)->where('name', '<>', 'Campaña histórica sintética '.$year)->exists()) {
                    continue;
                }
                $campaign = Campaign::query()->firstOrCreate(['name' => 'Campaña histórica sintética '.$year], [
                    'year' => $year, 'status' => 'archived', 'starts_on' => $year.'-12-01', 'ends_on' => $year.'-12-24',
                ]);
                if ($campaign->registrations()->exists()) {
                    continue;
                }
                $number = 0;
                foreach ($points as $territory) {
                    $count = (int) round($total * $territory['share']);
                    for ($index = 0; $index < $count; $index++) {
                        $sequence++;
                        $child = Child::query()->create([
                            'first_name' => 'Histórico '.$sequence, 'last_name' => 'Sintético', 'sex' => mt_rand(0, 1) ? 'F' : 'M',
                            'birth_date' => ($year - mt_rand(0, 10)).'-'.str_pad((string) mt_rand(1, 11), 2, '0', STR_PAD_LEFT).'-15',
                            'sector_id' => $territory['sector']->id, 'status' => 'active', 'duplicate_review_status' => 'no_aplica', 'created_by' => $admin->id,
                        ]);
                        $delivered = mt_rand(1, 1000) <= $territory['rate'] * 1000;
                        $entry = CampaignRegistration::query()->create([
                            'campaign_id' => $campaign->id, 'child_id' => $child->id, 'delivery_point_id' => $territory['point']->id,
                            'sequence_number' => ++$number, 'code' => 'HIS-'.$year.'-'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT),
                            'status' => $delivered ? RegistrationStatus::Delivered : RegistrationStatus::Registered,
                            'registered_at' => $year.'-11-15', 'created_by' => $admin->id,
                        ]);
                        if ($delivered) {
                            $link = DB::table('child_guardians')->insertGetId([
                                'child_id' => $child->id, 'guardian_id' => $guardian->id, 'relationship' => 'tutor',
                                'authorized_to_collect' => true, 'created_by' => $admin->id,
                            ]);
                            DB::table('deliveries')->insert([
                                'campaign_registration_id' => $entry->id, 'child_id' => $child->id, 'status' => 'entregada',
                                'recipient_type' => 'apoderado', 'receiver_guardian_id' => $guardian->id, 'receiver_guardian_link_id' => $link,
                                'recipient_name_snapshot' => 'Adulto histórico sintético', 'delivered_by' => $admin->id, 'delivered_at' => $year.'-12-20 12:00:00',
                                'created_at' => now(), 'updated_at' => now(),
                            ]);
                        }
                    }
                }
            }
        });
    }
}

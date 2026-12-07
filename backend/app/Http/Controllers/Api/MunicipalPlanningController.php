<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use App\Services\MunicipalPlanning;
use App\Services\ReportExport;
use App\Support\MunicipalPlanningFilters;
use App\Support\RoleNames;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class MunicipalPlanningController extends Controller
{
    private const HEADERS = [
        'Tipo de fila', 'Campaña', 'Año', 'Fecha de generación', 'Referencias de edad', 'Periodo de registro',
        'Periodo de entrega', 'Filtros aplicados', 'Territorio', 'Organización', 'Tipo de organización', 'Rango de edad', 'Sexo',
        'Demanda preliminar', 'Demanda validada', 'Pendientes de revisión', 'Entregas efectivas en periodo',
        'Demanda validada pendiente', 'Stock físico', 'Stock reservado', 'Stock disponible', 'Existencias utilizables sin reserva',
        'Reservas útiles para demanda pendiente', 'Reservas bloqueadas', 'Reservas de otras campañas',
        'Déficit estimado', 'Excedente estimado',
    ];

    public function index(Request $request, MunicipalPlanning $planning): JsonResponse
    {
        [$campaign, $filters] = $this->inputs($request);

        return response()->json(['data' => $planning->snapshot($campaign, $filters)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, MunicipalPlanning $planning, ReportExport $files, ActivityLogger $audit): Response
    {
        [$campaign, $filters] = $this->inputs($request);
        $snapshot = $planning->snapshot($campaign, $filters);
        $reference = $snapshot['reference'];
        $period = static fn (string $kind): string => ($filters[$kind.'_from'] ?? 'Desde el inicio').' — '.($filters[$kind.'_to'] ?? 'Hasta el corte');
        $common = [
            $campaign->name, $campaign->year, $snapshot['generated_at'],
            $reference['earliest'] === null ? 'Sin inscripciones en el filtro' : $reference['earliest'].' — '.$reference['latest'],
            $period('registration'), $period('delivery'), json_encode($filters, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ];
        $sex = ['F' => 'Femenino', 'M' => 'Masculino', 'unknown' => 'Sin informar'];
        $types = ['junta_vecinos' => 'Junta de Vecinos', 'jardin_infantil' => 'Jardín infantil', 'otra' => 'Otra organización'];
        $rows = [];
        foreach (['total' => [$snapshot['totals']], 'matrix' => $snapshot['groups']['matrix'] ?? [], 'territory' => $snapshot['groups']['territory'] ?? [], 'organization' => $snapshot['groups']['organization'] ?? []] as $kind => $group) {
            foreach ($group as $row) {
                $rows[] = [
                    ['total' => 'Total del filtro', 'matrix' => 'Detalle de planificación', 'territory' => 'Subtotal territorial', 'organization' => 'Subtotal organizacional'][$kind],
                    ...$common, $row['territory'] ?? ($kind !== 'total' ? 'Sin territorio' : null),
                    $row['organization'] ?? (in_array($kind, ['matrix', 'organization'], true) ? 'Sin organización' : null),
                    $types[$row['organization_type'] ?? ''] ?? null,
                    ($row['age_group'] ?? null) === 'unknown' ? 'Sin rango' : ($row['age_group'] ?? null), $sex[$row['sex'] ?? ''] ?? null,
                    $row['preliminary'], $row['validated'], $row['needs_review'], $row['effective_deliveries'], $row['validated_pending'],
                ];
            }
        }
        $supply = $snapshot['inventory'];
        $rows[] = [
            'Existencias compartidas y déficit de toda la campaña', ...$common, ...array_fill(0, 6, null),
            $supply['validated'], null, $supply['validated_delivered'], $supply['validated_pending'],
            $supply['physical'], $supply['reserved'], $supply['available'], $supply['usable_available'],
            $supply['covered_reservations'], $supply['blocked_reserved'], $supply['other_campaign_reservations'],
            $supply['deficit'], $supply['surplus'],
        ];
        $body = $files->xlsx(self::HEADERS, $rows);
        $audit->record('planning.exported', $request->user(), $campaign, ['row_count' => count($rows)]);

        return response($body)->withHeaders([
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="planificacion-'.$campaign->year.'.xlsx"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function inputs(Request $request): array
    {
        abort_unless($request->user()->hasRole(RoleNames::ADMINISTRATOR, 'web'), 403);
        Gate::authorize('campaigns.view');

        return MunicipalPlanningFilters::from($request);
    }
}

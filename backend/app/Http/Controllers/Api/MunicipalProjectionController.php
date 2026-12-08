<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Services\ActivityLogger;
use App\Services\MunicipalProjection;
use App\Services\ReportExport;
use App\Support\RoleNames;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** CR-09: proyección de compras para licitaciones a partir de campañas históricas. */
class MunicipalProjectionController extends Controller
{
    private const HEADERS = [
        'Nivel', 'Territorio', 'Rango de edad', 'Sexo', 'Beneficiarios históricos', 'Entregas históricas',
        'Participación histórica (%)', 'Tasa real de entrega (%)', 'Demanda proyectada', 'Entregas proyectadas', 'Juguetes a licitar',
    ];

    private const AGES = ['0-3' => '0 a 3 años', '4-7' => '4 a 7 años', '8-10' => '8 a 10 años', 'unknown' => 'Sin rango'];

    private const SEXES = ['F' => 'Femenino', 'M' => 'Masculino', 'unknown' => 'Sin informar'];

    public function index(Request $request, MunicipalProjection $projection): JsonResponse
    {
        return response()->json(['data' => $this->projection($request, $projection)])->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, MunicipalProjection $projection, ReportExport $files, ActivityLogger $audit): Response
    {
        $data = $this->projection($request, $projection);
        $line = fn (string $level, array $row): array => [
            $level, $row['territory'] ?? null, isset($row['age_group']) ? self::AGES[$row['age_group']] : null,
            isset($row['sex']) ? self::SEXES[$row['sex']] : null,
            $row['historical_registered'], $row['historical_delivered'], $row['share_pct'], $row['delivery_rate'],
            $row['projected_demand'], $row['projected_deliveries'], $row['purchase'],
        ];
        $assumptions = $data['assumptions'];
        $rows = [
            ['Campaña proyectada', $data['campaign']['name'].' ('.$data['campaign']['year'].')'],
            ['Campañas históricas usadas', implode(', ', array_map(fn (array $item) => $item['name'].' ('.$item['year'].')', $data['history'])) ?: 'Ninguna'],
            ['Crecimiento aplicado (%)', $assumptions['growth_pct'].($assumptions['growth_source'] === 'manual' ? ' (indicado por el usuario)' : ' (promedio histórico)')],
            ['Margen de seguridad (%)', $assumptions['margin_pct']],
            ['Generado', $data['generated_at']],
            [],
        ];
        foreach ($data['history'] as $campaign) {
            $rows[] = ['Histórico '.$campaign['year'], $campaign['name'], null, null, $campaign['registered'], $campaign['delivered'], null, $campaign['delivery_rate']];
        }
        $rows[] = $line('Total proyectado', $data['totals']);
        foreach ($data['territory'] as $row) {
            $rows[] = $line('Por territorio', $row);
        }
        foreach ($data['age'] as $row) {
            $rows[] = $line('Por edad', $row);
        }
        foreach ($data['sex'] as $row) {
            $rows[] = $line('Por sexo', $row);
        }
        foreach ($data['matrix'] as $row) {
            $rows[] = $line('Edad y sexo', $row);
        }
        foreach ($data['detail'] as $row) {
            $rows[] = $line('Detalle', $row);
        }

        $body = $files->xlsx(self::HEADERS, $rows);
        $audit->record('projection.exported', $request->user(), null, ['row_count' => count($rows)]);

        return response($body)->withHeaders([
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="proyeccion-compras-'.$data['campaign']['year'].'.xlsx"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function projection(Request $request, MunicipalProjection $projection): array
    {
        abort_unless($request->user()->hasRole(RoleNames::ADMINISTRATOR, 'web'), 403);
        Gate::authorize('campaigns.view');
        $data = $request->validate([
            'campaign_id' => ['required', 'integer', 'exists:campaigns,id'],
            'history_ids' => ['nullable', 'array', 'max:20'],
            'history_ids.*' => ['integer', 'distinct', 'exists:campaigns,id'],
            'margin_pct' => ['nullable', 'numeric', 'between:0,50'],
            'growth_pct' => ['nullable', 'numeric', 'between:-90,300'],
        ]);
        $target = Campaign::query()->findOrFail($data['campaign_id']);
        if (in_array($target->id, $data['history_ids'] ?? [], false)) {
            throw ValidationException::withMessages(['history_ids' => 'La campaña proyectada no puede ser parte del histórico.']);
        }
        $history = isset($data['history_ids'])
            ? Campaign::query()->whereKey($data['history_ids'])->orderBy('year')->get()
            : $projection->defaultHistory($target);

        return $projection->project(
            $target, $history,
            (float) ($data['margin_pct'] ?? 5),
            isset($data['growth_pct']) ? (float) $data['growth_pct'] : null,
        );
    }
}

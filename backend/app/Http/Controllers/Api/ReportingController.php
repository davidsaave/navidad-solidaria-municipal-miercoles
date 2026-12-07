<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Services\ActivityLogger;
use App\Services\CampaignReporting;
use App\Services\MunicipalWorkbook;
use App\Services\ReportExport;
use App\Support\RoleNames;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReportingController extends Controller
{
    private const MAX_EXPORT_ROWS = 10000;

    public function catalog(CampaignReporting $reporting)
    {
        $reports = [];
        foreach (CampaignReporting::PERMISSIONS as $report => $permissions) {
            if (Gate::allows('campaigns.view') && Gate::check($permissions)) {
                $reports[] = [
                    'key' => $report,
                    'label' => CampaignReporting::LABELS[$report],
                    'columns' => $reporting->columns($report),
                    'filters' => $reporting->filters($report),
                ];
            }
        }

        return response()->json(['data' => $reports])->header('Cache-Control', 'private, no-store');
    }

    public function summary(Request $request, CampaignReporting $reporting)
    {
        abort_unless($request->user()->hasRole(RoleNames::ADMINISTRATOR, 'web'), 403);
        Gate::authorize('campaigns.view');
        $filters = $request->validate(['campaign_id' => ['sometimes', 'integer', 'exists:campaigns,id']]);
        $campaign = isset($filters['campaign_id'])
            ? Campaign::query()->findOrFail($filters['campaign_id'])
            : Campaign::query()->orderByDesc('year')->orderByDesc('id')->first();

        return response()->json(['data' => $campaign ? $reporting->summary($campaign) : null])->header('Cache-Control', 'private, no-store');
    }

    public function dashboard(Request $request, CampaignReporting $reporting)
    {
        abort_unless($request->user()->hasRole(RoleNames::ADMINISTRATOR, 'web'), 403);
        Gate::authorize('campaigns.view');
        foreach (array_unique(array_merge(...array_values(CampaignReporting::PERMISSIONS))) as $permission) {
            Gate::authorize($permission);
        }
        $filters = $request->validate(['campaign_id' => ['required', 'integer', 'exists:campaigns,id']]);
        $campaign = Campaign::query()->findOrFail($filters['campaign_id']);

        return response()->json(['data' => $reporting->dashboard($campaign)])->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request, string $report, CampaignReporting $reporting)
    {
        $filters = $this->filters($request, $report, $reporting);
        $page = $reporting->rows($report, $filters)->paginate($filters['per_page'] ?? 25)
            ->through(fn ($row) => $reporting->project($report, $row));

        return response()->json($page)->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, string $report, CampaignReporting $reporting, ReportExport $files, ActivityLogger $audit, MunicipalWorkbook $workbook)
    {
        $filters = $this->filters($request, $report, $reporting);
        $format = $request->validate(['format' => ['required', Rule::in(['csv', 'xlsx'])]])['format'];
        abort_unless($request->user()->hasRole(RoleNames::ADMINISTRATOR, 'web'), 403);
        if ($format === 'xlsx') {
            return $workbook->download($report.'.xlsx', function (string $path) use ($workbook, $reporting, $filters, $report, $files, $audit, $request): void {
                [$campaign, $count] = $workbook->snapshot(function () use ($workbook, $reporting, $filters, $report, $path, $files): array {
                    $cut = now('America/Santiago')->toIso8601String();
                    $campaign = isset($filters['campaign_id']) ? Campaign::query()->findOrFail($filters['campaign_id']) : null;
                    $query = $reporting->rows($report, $filters);
                    $column = match ($report) {
                        'inventory' => 'sort_id',
                        'costs' => 'status',
                        default => 'id',
                    };
                    $count = 0;
                    $rows = (function () use ($query, $column, $report, $reporting, &$count) {
                        foreach ($query->lazyByIdDesc(500, $column) as $row) {
                            $count++;
                            $values = $reporting->project($report, $row);
                            if (isset($values['date'])) {
                                $values['date'] = new \DateTimeImmutable($values['date'], new \DateTimeZone('UTC'));
                            }
                            yield $values;
                        }
                    })();
                    $meta = (function () use ($campaign, $filters, $cut, &$count) {
                        yield ['Campaña', $campaign?->name];
                        yield ['Corte y generación', $cut];
                        yield ['Filtros', json_encode($filters, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)];
                        yield ['Filas', $count];
                    })();
                    $workbook->write($path, [
                        'Reporte' => [array_values($reporting->columns($report)), $rows],
                        'Metodología' => [['Campo', 'Valor'], $meta],
                    ], $files);

                    return [$campaign, $count];
                });
                $audit->record('report.exported', $request->user(), $campaign, [
                    'report' => $report, 'format' => 'xlsx', 'row_count' => $count, 'filters' => $filters, 'result' => 'generated',
                ]);
            }, fn () => $audit->record('report.exported', $request->user(), isset($filters['campaign_id']) ? Campaign::query()->find($filters['campaign_id']) : null, [
                'report' => $report, 'format' => 'xlsx', 'filters' => $filters, 'result' => 'failed',
            ]));
        }

        $rows = $reporting->rows($report, $filters)->limit(self::MAX_EXPORT_ROWS + 1)->get();
        if ($rows->count() > self::MAX_EXPORT_ROWS) {
            throw ValidationException::withMessages(['export' => 'Reduce el rango o aplica filtros. El máximo por archivo es de 10.000 filas.']);
        }
        $headers = array_values($reporting->columns($report));
        $data = $rows->map(fn ($row) => $reporting->project($report, $row));
        $body = $files->csv($headers, $data);
        $mime = 'text/csv; charset=UTF-8';
        $campaign = isset($filters['campaign_id']) ? Campaign::query()->findOrFail($filters['campaign_id']) : null;
        $audit->record('report.exported', $request->user(), $campaign, [
            'report' => $report, 'format' => $format, 'row_count' => $rows->count(),
        ]);

        return response($body)->withHeaders([
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="'.$report.'.'.$format.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function filters(Request $request, string $report, CampaignReporting $reporting): array
    {
        abort_unless(isset(CampaignReporting::PERMISSIONS[$report]), 404);
        Gate::authorize('campaigns.view');
        foreach (CampaignReporting::PERMISSIONS[$report] as $permission) {
            Gate::authorize($permission);
        }
        $supported = $reporting->filters($report);
        $rules = [
            'campaign_id' => $supported['campaign']
                ? [$report === 'movements' ? 'sometimes' : 'required', 'integer', 'exists:campaigns,id']
                : ['prohibited'],
            'sector_id' => $supported['sector'] ? ['sometimes', 'integer', 'exists:sectors,id'] : ['prohibited'],
            'point_id' => $supported['point'] ? ['sometimes', 'integer', 'exists:delivery_points,id'] : ['prohibited'],
            'status' => $supported['statuses'] ? ['sometimes', Rule::in($supported['statuses'])] : ['prohibited'],
            'from' => $supported['date'] ? ['sometimes', 'date_format:Y-m-d'] : ['prohibited'],
            'to' => $supported['date'] ? ['sometimes', 'date_format:Y-m-d'] : ['prohibited'],
            'page' => ['sometimes', 'integer', 'between:1,1000000'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
        $filters = $request->validate($rules);
        if (isset($filters['from'], $filters['to']) && $filters['to'] < $filters['from']) {
            throw ValidationException::withMessages(['to' => 'La fecha final debe ser igual o posterior a la inicial.']);
        }

        return $filters;
    }
}

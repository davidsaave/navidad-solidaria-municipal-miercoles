<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use App\Services\MunicipalAccountability;
use App\Services\MunicipalWorkbook;
use App\Services\ReportExport;
use App\Support\MunicipalPlanningFilters;
use App\Support\RoleNames;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class MunicipalAccountabilityController extends Controller
{
    public function index(Request $request, MunicipalAccountability $reports, MunicipalWorkbook $workbook)
    {
        [$campaign, $filters] = $this->inputs($request);

        return response()->json(['data' => $workbook->snapshot(fn () => $reports->preview($campaign, $filters))])
            ->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request, MunicipalAccountability $reports, MunicipalWorkbook $workbook, ReportExport $cells, ActivityLogger $audit)
    {
        [$campaign, $filters] = $this->inputs($request);

        return $workbook->download('rendicion-'.$campaign->year.'.xlsx', function (string $path) use ($campaign, $filters, $reports, $workbook, $cells, $audit, $request): void {
            $count = $workbook->snapshot(function () use ($campaign, $filters, $reports, $workbook, $cells, $path): int {
                $data = $reports->preview($campaign, $filters);

                return $workbook->write($path, $reports->sheets($campaign, $filters, $data), $cells);
            });
            $audit->record('report.exported', $request->user(), $campaign, [
                'report' => 'accountability', 'format' => 'xlsx', 'row_count' => $count, 'filters' => $filters, 'result' => 'generated',
            ]);
        }, fn () => $audit->record('report.exported', $request->user(), $campaign, [
            'report' => 'accountability', 'format' => 'xlsx', 'filters' => $filters, 'result' => 'failed',
        ]));
    }

    private function inputs(Request $request): array
    {
        abort_unless($request->user()->hasRole(RoleNames::ADMINISTRATOR, 'web'), 403);
        Gate::authorize('campaigns.view');
        Gate::authorize('campaign_registrations.view');
        Gate::authorize('inventory.manage');
        Gate::authorize('deliveries.receipts.view');

        return MunicipalPlanningFilters::from($request);
    }
}

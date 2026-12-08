<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CampaignRegistration;
use App\Services\MunicipalPlanning;
use App\Services\MunicipalRegistrationReview;
use App\Support\MunicipalPlanningFilters;
use App\Support\RoleNames;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MunicipalReviewController extends Controller
{
    public function index(Request $request, MunicipalPlanning $planning): JsonResponse
    {
        $this->authorizeReviewer($request);
        $fromPlanning = $request->boolean('planning');
        $filters = $request->validate([
            'campaign_id' => ['nullable', 'integer', 'min:1'],
            'sector_id' => ['nullable', 'integer', 'min:1'],
            'organization_id' => ['nullable', 'integer', 'min:1'],
            'status' => $fromPlanning ? ['nullable', 'string'] : ['nullable', Rule::in(['pending', 'validated', 'observed', 'duplicate', 'legacy', 'matches'])],
            'search' => ['nullable', 'string', 'max:120'],
        ]);
        $query = $this->entries();
        if ($fromPlanning) {
            Gate::authorize('reports.view');
            Gate::authorize('campaigns.view');
            [$campaign, $selection] = MunicipalPlanningFilters::from($request);
            $query->whereIn('id', $planning->selectedIds($campaign, $selection));
        } else {
            foreach (['campaign_id', 'organization_id'] as $key) {
                if (isset($filters[$key])) {
                    $query->where($key, $filters[$key]);
                }
            }
            if (isset($filters['sector_id'])) {
                $query->whereRelation('deliveryPoint', 'sector_id', $filters['sector_id']);
            }
            match ($filters['status'] ?? 'pending') {
                'legacy' => $query->whereNull('validation_status'),
                'matches' => $query->withUnresolvedMunicipalMatches(),
                'pending' => $query->where('validation_status', 'pending'),
                default => $query->where('validation_status', $filters['status']),
            };
        }
        if (! empty($filters['search'])) {
            $term = mb_strtolower(trim($filters['search']));
            $query->where(fn (Builder $q) => $q->whereRaw('strpos(lower(code), ?) > 0', [$term])
                ->orWhereHas('child', fn (Builder $child) => $child->whereRaw("strpos(lower(concat_ws(' ', first_name, last_name, second_last_name)), ?) > 0", [$term])));
        }

        return response()->json($query->orderByDesc('id')->paginate(20)->through($this->summary(...)))
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, CampaignRegistration $registration): JsonResponse
    {
        $this->authorizeReviewer($request);
        $entry = $this->entries()->findOrFail($registration->id);
        $matches = DB::table('municipal_registration_matches as m')
            ->join('children as c', 'c.id', '=', 'm.candidate_child_id')
            ->join('campaign_registrations as r', 'r.id', '=', 'm.campaign_registration_id')
            ->join('children as source', 'source.id', '=', 'r.child_id')
            ->where(fn ($q) => $q->where('r.id', $entry->id)->orWhere('m.candidate_child_id', $entry->child_id))
            ->orderBy('m.id')->get([
                'm.id', 'r.id as registration_id', 'm.resolution',
                'source.first_name as source_first_name', 'source.last_name as source_last_name',
                'source.second_last_name as source_second_last_name', 'source.birth_date as source_birth_date',
                'c.first_name', 'c.last_name', 'c.second_last_name', 'c.birth_date', 'c.document_type',
                // Solo se indica si el documento coincide; el número nunca sale de la base cifrada.
                DB::raw('coalesce(source.rut_hmac = c.rut_hmac, false) as same_document'),
            ]);
        $history = DB::table('municipal_registration_decisions as d')->join('users as u', 'u.id', '=', 'd.actor_id')
            ->where('campaign_registration_id', $entry->id)->orderByDesc('d.id')
            ->get(['d.id', 'decision', 'reason', 'decided_at', 'municipal_registration_match_id', 'u.name as actor']);

        return response()->json(['data' => $this->summary($entry) + ['matches' => $matches, 'history' => $history]])
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, CampaignRegistration $registration, MunicipalRegistrationReview $review): JsonResponse
    {
        $this->authorizeReviewer($request);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['validated', 'observed', 'distinct', 'duplicate'])],
            'reason' => ['required_if:decision,observed,distinct,duplicate', 'nullable', 'string', 'max:1000'],
            'match_id' => ['required_if:decision,distinct,duplicate', 'nullable', 'integer', 'min:1'],
        ]);
        $review->decide($request->user(), $registration, $data);

        return $this->show($request, $registration);
    }

    private function authorizeReviewer(Request $request): void
    {
        abort_unless($request->user()->hasRole(RoleNames::ADMINISTRATOR, 'web'), 403);
    }

    private function entries(): Builder
    {
        return CampaignRegistration::query()->with(['child', 'campaign', 'organization', 'deliveryPoint.sector']);
    }

    private function summary(CampaignRegistration $entry): array
    {
        return [
            'id' => $entry->id, 'code' => $entry->code, 'status' => $entry->status, 'validation_status' => $entry->validation_status,
            'child' => trim($entry->child->first_name.' '.$entry->child->last_name.' '.$entry->child->second_last_name),
            'birth_date' => $entry->child->birth_date->toDateString(), 'sex' => $entry->child->sex,
            'campaign' => $entry->campaign->name, 'territory' => $entry->deliveryPoint->sector->name, 'organization' => $entry->organization?->name,
            'point' => $entry->deliveryPoint->name, 'age' => $entry->ageAtCampaignReference(), 'age_group' => $entry->ageGroup(),
            'document_type' => $entry->child->document_type,
            'duplicate_justification' => $entry->duplicate_justification,
        ];
    }
}

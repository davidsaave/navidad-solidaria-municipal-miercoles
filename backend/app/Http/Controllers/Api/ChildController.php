<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Child;
use App\Services\ChildRegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChildController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:200'], 'sector_id' => ['nullable', 'integer', 'exists:sectors,id'],
            'campaign_id' => ['nullable', 'integer', 'exists:campaigns,id'], 'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = Child::query()->with('sector:id,code,name')->withCount('campaignRegistrations')->orderBy('last_name')->orderBy('first_name');
        if (isset($filters['sector_id'])) {
            $query->where('sector_id', $filters['sector_id']);
        }
        if (isset($filters['campaign_id'])) {
            $query->whereHas('campaignRegistrations', fn ($builder) => $builder->where('campaign_id', $filters['campaign_id']));
        }
        if (! empty($filters['search'])) {
            $search = mb_strtolower(addcslashes($filters['search'], '%_\\'));
            $query->where(fn ($builder) => $builder->whereRaw('LOWER(first_name) LIKE ?', ["%{$search}%"])
                ->orWhereRaw('LOWER(last_name) LIKE ?', ["%{$search}%"])
                ->orWhereRaw('LOWER(second_last_name) LIKE ?', ["%{$search}%"]));
        }

        $page = $query->paginate($filters['per_page'] ?? 15);
        $page->getCollection()->transform(fn (Child $child): array => $this->serialize($child));

        return $page;
    }

    public function potentialDuplicates(Request $request, ChildRegistrationService $children): JsonResponse
    {
        $matches = $children->potentialDuplicates($request->user(), $request->all());
        $campaignId = $request->validate(['campaign_id' => ['nullable', 'integer', 'min:1']])['campaign_id'] ?? null;

        return response()->json(['data' => $matches->map(fn (Child $child): array => [
            // CR-05: advierte si el menor ya tiene una inscripción vigente en la campaña elegida.
            'registered_in_campaign' => $campaignId !== null && $child->campaignRegistrations()
                ->where('campaign_id', $campaignId)->where('status', '<>', 'anulado')->exists(),
            'id' => $child->id,
            'first_name' => $child->first_name,
            'last_name' => $child->last_name,
            'second_last_name' => $child->second_last_name,
            'birth_date' => $child->birth_date?->toDateString(),
            'duplicate_review_status' => $child->duplicate_review_status,
            'registration_count' => $child->campaignRegistrations()->count(),
        ])->values()]);
    }

    public function show(Child $child): JsonResponse
    {
        return response()->json(['data' => $this->serialize($child->load('sector:id,code,name')->loadCount('campaignRegistrations'))]);
    }

    private function serialize(Child $child): array
    {
        return [
            'id' => $child->id,
            'first_name' => $child->first_name,
            'last_name' => $child->last_name,
            'second_last_name' => $child->second_last_name,
            'birth_date' => $child->birth_date?->toDateString(),
            'sex' => $child->sex,
            'address' => $child->address,
            'observations' => $child->observations,
            'sector' => $child->sector,
            'duplicate_review_status' => $child->duplicate_review_status,
            'campaign_registrations_count' => $child->campaign_registrations_count,
        ];
    }
}

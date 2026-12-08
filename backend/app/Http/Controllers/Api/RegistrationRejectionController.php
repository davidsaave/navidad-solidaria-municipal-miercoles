<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RegistrationRejectionRequest;
use App\Services\RegistrationRejectionService;
use App\Support\PermissionCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RegistrationRejectionController extends Controller
{
    public function lookup(Request $request, RegistrationRejectionService $service): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);
        $registration = $service->findEligible($request->user(), $data['code']);

        return response()->json(['data' => ['code' => $registration->code, 'campaign' => $registration->campaign->name]]);
    }

    public function store(Request $request, RegistrationRejectionService $service): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:32'], 'reason' => ['required', 'string', 'max:1000']]);
        $item = $service->submit($request->user(), $data['code'], $data['reason']);

        return response()->json(['data' => $this->summary($item)], 201);
    }

    public function own(Request $request)
    {
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return RegistrationRejectionRequest::query()->where('requester_id', $request->user()->id)
            ->whereHas('registration', fn (Builder $query) => $query->visibleInPortal($request->user()))
            ->with('registration:id,code')->orderByDesc('id')->paginate(15, page: $data['page'] ?? null)
            ->through(fn (RegistrationRejectionRequest $item): array => $this->summary($item));
    }

    public function reviewQueue(Request $request, RegistrationRejectionService $service)
    {
        abort_unless($request->user()->can(PermissionCatalog::REVIEW_REJECTION), 403);
        $data = $request->validate([
            'view' => ['sometimes', Rule::in(['pending', 'history', 'accepted', 'denied'])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $view = $data['view'] ?? 'pending';
        $history = $view !== 'pending';
        $status = match ($view) {
            'accepted' => RegistrationRejectionRequest::APPROVED,
            'denied' => RegistrationRejectionRequest::DENIED,
            default => RegistrationRejectionRequest::PENDING,
        };

        return RegistrationRejectionRequest::query()
            ->where('status', $view === 'history' ? '<>' : '=', $status)
            ->with(['registration:id,code,status,child_id', 'registration.child:id,first_name,last_name,second_last_name', 'requester:id,name', 'reviewer:id,name'])
            ->orderByDesc('id')->paginate(15, page: $data['page'] ?? null)
            ->through(fn (RegistrationRejectionRequest $item): array => $this->summary($item) + [
                'id' => $item->id,
                'child' => trim(implode(' ', array_filter($item->registration->child->only(['first_name', 'last_name', 'second_last_name'])))),
                'requester' => $item->requester->name,
                'reason' => $item->reason,
                'reviewer' => $item->reviewer?->name,
                'justification' => $item->justification,
                'eligible' => ! $history && $service->isEligible($item->registration),
                'can_resolve' => ! $history && (int) $item->requester_id !== (int) $request->user()->id,
            ]);
    }

    public function resolve(Request $request, int $rejection, RegistrationRejectionService $service): JsonResponse
    {
        abort_unless($request->user()->can(PermissionCatalog::REVIEW_REJECTION), 403);
        $data = $request->validate([
            'decision' => ['required', Rule::in([RegistrationRejectionRequest::APPROVED, RegistrationRejectionRequest::DENIED])],
            'justification' => ['required', 'string', 'max:1000'],
        ]);
        $item = $service->resolve($request->user(), RegistrationRejectionRequest::query()->findOrFail($rejection), $data['decision'], $data['justification']);

        return response()->json(['data' => $this->summary($item)]);
    }

    private function summary(RegistrationRejectionRequest $item): array
    {
        return [
            'code' => $item->registration->code,
            'status' => $item->status,
            'requested_at' => $item->requested_at->toISOString(),
            'resolved_at' => $item->resolved_at?->toISOString(),
        ];
    }
}

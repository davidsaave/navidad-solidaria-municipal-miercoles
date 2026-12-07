<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdministrativeContinuity;
use App\Services\AdminUserManager;
use App\Support\RoleNames;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class AdministrativeContinuityController extends Controller
{
    public function index(Request $request, AdministrativeContinuity $continuity): JsonResponse
    {
        abort_unless($request->user()->hasRole(RoleNames::ADMINISTRATOR, 'web'), 403);

        return response()->json($continuity->snapshot())->header('Cache-Control', 'no-store');
    }

    public function renew(Request $request, User $user, AdminUserManager $manager): JsonResponse
    {
        abort_unless($request->user()->hasRole(RoleNames::ADMINISTRATOR, 'web'), 403);
        $data = $request->validate([
            'approval_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', Rule::in(['continuity_review', 'assignment_extended', 'expiry_alignment'])],
            'expires_at' => ['required', 'date_format:Y-m-d\TH:i:sP'],
        ]);
        $approval = $manager->renewActivation(
            $request->user(), $user, (int) $data['approval_id'], $data['reason'],
            Carbon::parse($data['expires_at'])->utc()
        );

        return response()->json([
            'approval_id' => $approval->id,
            'issued_at' => $approval->created_at->utc()->toIso8601String(),
            'expires_at' => $approval->expires_at->utc()->toIso8601String(),
        ], 201);
    }
}

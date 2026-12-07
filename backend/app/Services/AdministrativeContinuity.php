<?php

namespace App\Services;

use App\Models\User;
use App\Support\RoleNames;
use Illuminate\Support\Carbon;

class AdministrativeContinuity
{
    public function snapshot(): array
    {
        $now = Carbon::now('UTC')->toImmutable();
        $thresholds = collect(config('administrative_continuity.alert_days'))
            ->filter(fn ($value) => filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 365]]) !== false)
            ->map(fn ($value) => (int) $value)
            ->unique()->sort()->values();
        $admins = User::query()->role(RoleNames::ADMINISTRATOR, 'web')
            ->with(['roles', 'activationApproval'])->orderBy('id')->get();
        $eligible = $admins->filter(fn (User $user) => $user->canSignIn($now));
        $approvals = $admins->where('activation_review_required', true)
            ->filter(fn (User $user) => $user->hasMatchingActivationApproval())
            ->map(function (User $user) use ($now, $thresholds): array {
                $approval = $user->activationApproval;
                $expired = $approval->expires_at->lte($now);

                return [
                    'user_id' => $user->id,
                    'approval_id' => $approval->id,
                    'expires_at' => $approval->expires_at->utc()->toIso8601String(),
                    'expired' => $expired,
                    'threshold_days' => $expired || ! $user->is_active ? null : $thresholds->first(
                        fn (int $days) => $approval->expires_at->lte($now->addDays($days))
                    ),
                    'renewable' => $user->is_active && ! $expired,
                ];
            })->values();
        $expiringDays = $eligible->where('activation_review_required', true)
            ->groupBy(fn (User $user) => $user->activationApproval->expires_at->utc()->toDateString());
        $simultaneous = $expiringDays->filter(fn ($users) => $users->count() > 1)
            ->map(fn ($users, string $date) => ['date' => $date, 'count' => $users->count()])
            ->sortKeys()->values();

        return [
            'eligible_count' => $eligible->count(),
            'coverage' => $thresholds->map(fn (int $days) => [
                'days' => $days,
                'eligible_count' => $eligible->filter(fn (User $user) => ! $user->activation_review_required
                    || $user->activationApproval->expires_at->gt($now->addDays($days)))->count(),
            ]),
            'simultaneous' => $simultaneous,
            'approvals' => $approvals,
        ];
    }
}

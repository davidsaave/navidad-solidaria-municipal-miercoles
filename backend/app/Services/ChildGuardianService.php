<?php

namespace App\Services;

use App\Models\Child;
use App\Models\Guardian;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ChildGuardianService
{
    public function __construct(private readonly ActivityLogger $activityLogger) {}

    public function link(User $actor, Child $child, Guardian $guardian, array $input, bool $portal = false): void
    {
        if ($portal) {
            abort_unless($actor->can('campaign_registrations.create') && (int) $child->created_by === (int) $actor->id, 403);
        } else {
            $this->assertPermission($actor);
        }
        $data = Validator::make($input, [
            'relationship' => ['required', 'string', 'max:40'],
            'is_primary' => ['sometimes', 'boolean'],
            'authorized_to_collect' => ['sometimes', 'boolean'],
        ])->validate();

        DB::transaction(function () use ($actor, $child, $guardian, $data): void {
            Child::query()->lockForUpdate()->findOrFail($child->getKey());
            $guardian = Guardian::query()->lockForUpdate()->findOrFail($guardian->getKey());

            if (! $guardian->is_active) {
                throw ValidationException::withMessages(['guardian' => 'El apoderado no está activo.']);
            }

            $isPrimary = (bool) ($data['is_primary'] ?? false);
            if ($isPrimary) {
                DB::table('child_guardians')
                    ->where('child_id', $child->getKey())
                    ->whereNull('ended_at')
                    ->update(['is_primary' => false, 'updated_at' => now()]);
            }

            $currentLink = DB::table('child_guardians')
                ->where('child_id', $child->getKey())
                ->where('guardian_id', $guardian->getKey())
                ->whereNull('ended_at')
                ->lockForUpdate()
                ->first();
            $linkData = [
                'relationship' => trim($data['relationship']),
                'is_primary' => $isPrimary,
                'authorized_to_collect' => (bool) ($data['authorized_to_collect'] ?? false),
                'updated_at' => now(),
            ];

            if ($currentLink) {
                DB::table('child_guardians')->where('id', $currentLink->id)->update($linkData);
            } else {
                DB::table('child_guardians')->insert($linkData + [
                    'child_id' => $child->getKey(),
                    'guardian_id' => $guardian->getKey(),
                    'created_by' => $actor->getKey(),
                    'created_at' => now(),
                ]);
            }

            $this->activityLogger->record('child.guardian_linked', $actor, $child, [
                'guardian_id' => $guardian->getKey(),
                'is_primary' => $isPrimary,
                'authorized_to_collect' => (bool) ($data['authorized_to_collect'] ?? false),
            ]);
        }, attempts: 3);
    }

    public function end(User $actor, Child $child, Guardian $guardian): void
    {
        $this->assertPermission($actor);

        DB::transaction(function () use ($actor, $child, $guardian): void {
            Child::query()->lockForUpdate()->findOrFail($child->getKey());
            $updated = DB::table('child_guardians')
                ->where('child_id', $child->getKey())
                ->where('guardian_id', $guardian->getKey())
                ->whereNull('ended_at')
                ->update(['ended_at' => now(), 'is_primary' => false, 'authorized_to_collect' => false, 'updated_at' => now()]);

            if ($updated === 0) {
                throw ValidationException::withMessages(['guardian' => 'La relación vigente no existe.']);
            }

            $this->activityLogger->record('child.guardian_link_ended', $actor, $child, ['guardian_id' => $guardian->getKey()]);
        }, attempts: 3);
    }

    private function assertPermission(User $actor): void
    {
        if (! $actor->can('children.create')) {
            throw ValidationException::withMessages(['authorization' => 'No tienes autorización para esta operación.']);
        }
    }
}

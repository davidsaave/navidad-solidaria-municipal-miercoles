<?php

namespace App\Services;

use App\Enums\AssignmentStatus;
use App\Enums\InventoryMovementType;
use App\Enums\RegistrationStatus;
use App\Models\CampaignRegistration;
use App\Models\DeliveryPoint;
use App\Models\InventoryBalance;
use App\Models\InventoryMovement;
use App\Models\Toy;
use App\Models\ToyAssignment;
use App\Models\User;
use App\Support\RoleNames;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function __construct(private readonly ActivityLogger $audit) {}

    public function adjust(User $actor, int $toyId, ?int $pointId, int $delta, string $reason): InventoryMovement
    {
        $this->authorize($actor);
        $reason = trim($reason);
        if ($delta === 0) {
            throw ValidationException::withMessages(['quantity' => 'La variación debe ser distinta de cero.']);
        }
        if ($reason === '' || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => 'Indica un motivo de hasta 1000 caracteres.']);
        }

        return DB::transaction(function () use ($actor, $toyId, $pointId, $delta, $reason): InventoryMovement {
            $balance = $this->lockedBalance($toyId, $pointId);
            $physical = $balance->on_hand_quantity + $delta;
            if ($physical < $balance->reserved_quantity || ! is_int($physical)) {
                throw ValidationException::withMessages(['quantity' => 'El stock físico resultante debe cubrir las unidades reservadas y estar dentro del rango permitido.']);
            }
            $balance->update(['on_hand_quantity' => $physical]);

            return $this->movement($actor, $balance, InventoryMovementType::Adjustment, $delta, 0, ['reason' => $reason]);
        }, attempts: 3);
    }

    public function receiveCentral(User $actor, Toy $toy, int $quantity): InventoryMovement
    {
        abort_unless($actor->hasRole(RoleNames::ADMINISTRATOR, 'web'), 403);
        if ($quantity < 1) {
            throw ValidationException::withMessages(['quantity' => 'La cantidad debe ser positiva.']);
        }

        return $this->adjust($actor, $toy->id, null, $quantity, 'Entrada a bodega central');
    }

    public function distribute(User $actor, Toy $toy, int $pointId, int $quantity): void
    {
        abort_unless($actor->hasRole(RoleNames::ADMINISTRATOR, 'web'), 403);
        if ($quantity < 1) {
            throw ValidationException::withMessages(['quantity' => 'La cantidad debe ser positiva.']);
        }

        DB::transaction(function () use ($actor, $toy, $pointId, $quantity): void {
            $point = DeliveryPoint::query()->lockForUpdate()->findOrFail($pointId);
            if (! $point->is_active) {
                throw ValidationException::withMessages(['delivery_point_id' => 'El punto de entrega está inactivo.']);
            }
            $reference = (string) Str::uuid();
            $reason = 'Distribución de bodega central al punto '.$pointId.' · '.$reference;
            $this->adjust($actor, $toy->id, null, -$quantity, $reason);
            $this->adjust($actor, $toy->id, $pointId, $quantity, $reason);
        }, attempts: 3);
    }

    public function setMinimum(User $actor, int $toyId, int $pointId, int $minimum): InventoryBalance
    {
        $this->authorize($actor);
        if ($minimum < 0 || $minimum > 2147483647) {
            throw ValidationException::withMessages(['minimum_quantity' => 'El mínimo está fuera del rango permitido.']);
        }

        return DB::transaction(function () use ($toyId, $pointId, $minimum): InventoryBalance {
            $balance = $this->lockedBalance($toyId, $pointId);
            $balance->minimum_quantity = $minimum;
            $balance->save();

            return $balance->refresh();
        }, attempts: 3);
    }

    private function lockedBalance(int $toyId, ?int $pointId): InventoryBalance
    {
        $now = now();
        try {
            InventoryBalance::query()->insertOrIgnore([
                'toy_id' => $toyId, 'delivery_point_id' => $pointId, 'created_at' => $now, 'updated_at' => $now,
            ]);
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23503') {
                throw $exception;
            }
            throw ValidationException::withMessages(['toy_id' => 'El juguete o el punto de entrega ya no existe.']);
        }

        return InventoryBalance::query()->where('toy_id', $toyId)->where('delivery_point_id', $pointId)
            ->lockForUpdate()->firstOrFail();
    }

    public function reserve(User $actor, CampaignRegistration $registration, Toy $toy, int $quantity = 1, bool $duringRegistration = false, bool $portal = false): ToyAssignment
    {
        if ($portal) {
            abort_unless($duringRegistration && $quantity === 1 && $actor->can('campaign_registrations.create')
                && (int) $registration->created_by === (int) $actor->id && $registration->validation_status === 'pending', 403);
        } else {
            $this->authorize($actor);
        }
        if ($quantity < 1) {
            throw ValidationException::withMessages(['quantity' => 'La cantidad debe ser positiva.']);
        }

        return DB::transaction(function () use ($actor, $registration, $toy, $quantity, $duringRegistration): ToyAssignment {
            MunicipalRegistrationReview::lock();
            $registration = CampaignRegistration::query()->lockForUpdate()->findOrFail($registration->id);
            MunicipalRegistrationReview::assertEligible($registration, allowPending: $duringRegistration);
            if ($registration->validation_status !== null && ($quantity !== 1
                || $registration->assignments()->where('status', AssignmentStatus::Reserved)->exists())) {
                throw ValidationException::withMessages(['registration' => 'La inscripción solo admite un regalo reservado.']);
            }
            if (! in_array($registration->status, [RegistrationStatus::Registered, RegistrationStatus::ToyAssigned], true)) {
                throw ValidationException::withMessages(['registration' => 'La inscripción no admite nuevas reservas.']);
            }

            $balance = InventoryBalance::query()->where('toy_id', $toy->id)
                ->where('delivery_point_id', $registration->delivery_point_id)->lockForUpdate()->first();
            if (! $balance || ($balance->on_hand_quantity - $balance->reserved_quantity) < $quantity) {
                throw ValidationException::withMessages(['quantity' => 'No hay stock disponible suficiente.']);
            }
            if ($registration->assignments()->where('inventory_balance_id', $balance->id)
                ->whereIn('status', [AssignmentStatus::Reserved, AssignmentStatus::Delivered])->exists()) {
                throw ValidationException::withMessages(['toy_id' => 'El juguete ya tiene una asignación vigente para esta inscripción.']);
            }

            $balance->increment('reserved_quantity', $quantity);
            $assignment = ToyAssignment::query()->create([
                'campaign_registration_id' => $registration->id,
                'delivery_point_id' => $registration->delivery_point_id,
                'inventory_balance_id' => $balance->id,
                'quantity' => $quantity,
                'status' => AssignmentStatus::Reserved,
                'assigned_by' => $actor->id,
                'reserved_at' => now(),
            ]);
            $this->movement($actor, $balance->fresh(), InventoryMovementType::Reservation, 0, $quantity, ['toy_assignment_id' => $assignment->id]);
            $registration->update(['status' => RegistrationStatus::ToyAssigned]);
            $this->audit->record('inventory.reserved', $actor, $assignment, ['quantity' => $quantity, 'toy_id' => $toy->id]);

            return $assignment;
        }, attempts: 3);
    }

    public function cancelReservation(User $actor, ToyAssignment $assignment, string $reason): ToyAssignment
    {
        $this->authorize($actor);
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'El motivo es obligatorio.']);
        }

        return DB::transaction(function () use ($actor, $assignment, $reason): ToyAssignment {
            $current = ToyAssignment::query()->findOrFail($assignment->id);
            $registration = CampaignRegistration::query()->lockForUpdate()->findOrFail($current->campaign_registration_id);
            $assignment = ToyAssignment::query()->lockForUpdate()->findOrFail($assignment->id);
            if ($assignment->status !== AssignmentStatus::Reserved) {
                throw ValidationException::withMessages(['assignment' => 'Solo se pueden liberar reservas vigentes.']);
            }
            $balance = InventoryBalance::query()->lockForUpdate()->findOrFail($assignment->inventory_balance_id);
            $balance->decrement('reserved_quantity', $assignment->quantity);
            $assignment->update(['status' => AssignmentStatus::Cancelled, 'cancelled_by' => $actor->id, 'cancelled_at' => now(), 'cancellation_reason' => trim($reason)]);
            $this->movement($actor, $balance->fresh(), InventoryMovementType::ReservationRelease, 0, -$assignment->quantity, ['toy_assignment_id' => $assignment->id, 'reason' => trim($reason)]);

            if (! $registration->assignments()->where('status', AssignmentStatus::Reserved)->exists()) {
                $registration->update(['status' => RegistrationStatus::Registered]);
            }
            $this->audit->record('inventory.reservation_cancelled', $actor, $assignment, ['quantity' => $assignment->quantity]);

            return $assignment;
        }, attempts: 3);
    }

    public function movement(User $actor, InventoryBalance $balance, InventoryMovementType $type, int $onHandDelta, int $reservedDelta, array $source): InventoryMovement
    {
        $balance->refresh();

        return InventoryMovement::query()->create(array_merge([
            'inventory_balance_id' => $balance->id, 'movement_type' => $type,
            'on_hand_delta' => $onHandDelta, 'reserved_delta' => $reservedDelta,
            'on_hand_after' => $balance->on_hand_quantity, 'reserved_after' => $balance->reserved_quantity,
            'idempotency_key' => (string) Str::uuid(), 'created_by' => $actor->id, 'occurred_at' => now(),
        ], $source));
    }

    private function authorize(User $actor): void
    {
        if (! $actor->can('inventory.manage')) {
            throw ValidationException::withMessages(['authorization' => 'No tienes autorización para gestionar inventario.']);
        }
    }
}

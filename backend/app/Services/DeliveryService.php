<?php

namespace App\Services;

use App\Enums\AssignmentStatus;
use App\Enums\AuthorizationMethod;
use App\Enums\DeliveryRecipientType;
use App\Enums\DeliveryStatus;
use App\Enums\InventoryMovementType;
use App\Enums\RegistrationStatus;
use App\Models\CampaignRegistration;
use App\Models\Delivery;
use App\Models\DeliveryAuthorization;
use App\Models\DeliveryReceipt;
use App\Models\Guardian;
use App\Models\InventoryBalance;
use App\Models\InventoryMovement;
use App\Models\Organization;
use App\Models\ToyAssignment;
use App\Models\User;
use App\Support\IdCardScan;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DeliveryService
{
    public function __construct(
        private readonly DeliveryAuthorizationService $authorizations,
        private readonly InventoryService $inventory,
        private readonly ActivityLogger $audit,
        private readonly RutProtectionService $rutProtection,
        private readonly DeliveryEvidenceService $evidence,
        private readonly DeliveryEvidenceStorage $storage,
    ) {}

    /**
     * @param  array{format: string, payload: string}|null  $idScan  CR-06: código leído de la cédula de quien retira.
     * @param  array{justification: string, name: string, rut: string, organization_id: int}|null  $subsidiary  CR-07: retiro subsidiario.
     */
    public function deliver(User $actor, CampaignRegistration $registration, Guardian|DeliveryAuthorization|null $recipient, ?UploadedFile $signature = null, ?string $code = null, ?string $recipientRut = null, ?UploadedFile $photo = null, ?array $idScan = null, ?array $subsidiary = null): DeliveryReceipt
    {
        $this->authorize($actor, 'deliveries.register');
        if (($recipient === null) === ($subsidiary === null)) {
            throw ValidationException::withMessages(['recipient' => 'Indica un receptor o un retiro subsidiario.']);
        }
        if ($subsidiary !== null && $signature === null) {
            throw ValidationException::withMessages(['signature' => 'El retiro subsidiario requiere la firma del representante.']);
        }
        $scanEvidence = $idScan === null ? null : $this->verifyIdScan($idScan, $subsidiary['rut'] ?? $recipientRut);
        if ($signature && ! in_array($signature->getMimeType(), ['image/png', 'image/jpeg'], true)) {
            throw ValidationException::withMessages(['signature' => 'La firma debe ser PNG o JPEG.']);
        }
        $registration->loadMissing(['child', 'campaign']);
        $assignments = $registration->assignments()->where('status', AssignmentStatus::Reserved)->with('inventoryBalance.toy')->orderBy('id')->get();
        if ($assignments->isEmpty()) {
            throw ValidationException::withMessages(['assignment' => 'La inscripción no tiene juguetes reservados.']);
        }

        $signaturePath = $signature ? $this->storage->put($signature, 'delivery-signatures', $signature->getMimeType()) : null;
        if ($signature && ! $signaturePath) {
            throw ValidationException::withMessages(['signature' => 'No fue posible guardar la firma privada.']);
        }
        $photoKeys = [];
        try {
            $result = DB::transaction(function () use ($actor, $registration, $recipient, $signature, $signaturePath, $code, $recipientRut, $photo, $scanEvidence, $subsidiary, &$photoKeys): DeliveryReceipt {
                MunicipalRegistrationReview::lock();
                $registration = CampaignRegistration::query()->lockForUpdate()->with(['child', 'campaign'])->findOrFail($registration->id);
                $currentActor = User::query()->lockForUpdate()->findOrFail($actor->id);
                abort_unless($currentActor->canSignIn(), 401);
                $this->authorize($currentActor, 'deliveries.register');
                if ($actor->isPointDeliverer() || $currentActor->isPointDeliverer()) {
                    abort_unless($currentActor->isPointDeliverer() && $currentActor->canDeliverAt($registration->delivery_point_id), 404);
                }
                MunicipalRegistrationReview::assertEligible($registration);
                if ($registration->status !== RegistrationStatus::ToyAssigned || $registration->currentDelivery()->exists()) {
                    throw ValidationException::withMessages(['registration' => 'La inscripción no está disponible para entrega.']);
                }
                $assignments = $registration->assignments()
                    ->where('status', AssignmentStatus::Reserved)
                    ->orderBy('inventory_balance_id')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
                if ($registration->validation_status !== null && $assignments->sum('quantity') !== 1) {
                    throw ValidationException::withMessages(['registration' => 'La inscripción requiere una única unidad reservada.']);
                }
                if ($assignments->isEmpty()) {
                    throw ValidationException::withMessages(['assignment' => 'La inscripción no tiene juguetes reservados.']);
                }
                foreach ($assignments as $assignment) {
                    $balance = InventoryBalance::query()->lockForUpdate()->findOrFail($assignment->inventory_balance_id);
                    if ($assignment->status !== AssignmentStatus::Reserved || $balance->on_hand_quantity < $assignment->quantity || $balance->reserved_quantity < $assignment->quantity) {
                        throw ValidationException::withMessages(['inventory' => 'La reserva ya no está disponible.']);
                    }
                }

                $representative = $subsidiary === null ? [] : $this->subsidiaryFields($registration, $subsidiary);
                [$type, $guardian, $guardianLinkId, $authorization, $recipientName] = $subsidiary === null
                    ? $this->resolveRecipient($registration, $recipient, $code, $recipientRut)
                    : [DeliveryRecipientType::Subsidiary, null, null, null, $representative['representative_name']];
                DeliveryAuthorization::query()
                    ->where('campaign_registration_id', $registration->id)
                    ->whereNull('revoked_at')
                    ->whereNull('consumed_at')
                    ->when($authorization, fn ($query) => $query->whereKeyNot($authorization->id))
                    ->update(['revoked_at' => now(), 'code_hmac' => null, 'updated_at' => now()]);

                $delivery = Delivery::query()->create([
                    'campaign_registration_id' => $registration->id, 'status' => DeliveryStatus::Delivered,
                    'child_id' => $registration->child_id,
                    'recipient_type' => $type, 'receiver_guardian_id' => $guardian?->id,
                    'receiver_guardian_link_id' => $guardianLinkId,
                    'delivery_authorization_id' => $authorization?->id, 'recipient_name_snapshot' => $recipientName,
                    'delivered_by' => $actor->id, 'delivered_at' => now(),
                ] + $representative + ($scanEvidence ?? []));
                $itemSnapshots = [];
                foreach ($assignments as $assignment) {
                    $balance = InventoryBalance::query()->whereKey($assignment->inventory_balance_id)->lockForUpdate()->firstOrFail();
                    $balance->update([
                        'on_hand_quantity' => $balance->on_hand_quantity - $assignment->quantity,
                        'reserved_quantity' => $balance->reserved_quantity - $assignment->quantity,
                    ]);
                    $assignment->update(['status' => AssignmentStatus::Delivered, 'delivered_at' => now()]);
                    $toy = $balance->toy;
                    $delivery->items()->create([
                        'campaign_registration_id' => $registration->id, 'toy_assignment_id' => $assignment->id,
                        'quantity' => $assignment->quantity, 'toy_name_snapshot' => $toy->name, 'toy_sku_snapshot' => $toy->sku,
                    ]);
                    $itemSnapshots[] = ['name' => $toy->name, 'sku' => $toy->sku, 'quantity' => $assignment->quantity];
                    $this->inventory->movement($actor, $balance->fresh(), InventoryMovementType::Delivery, -$assignment->quantity, -$assignment->quantity, ['toy_assignment_id' => $assignment->id, 'delivery_id' => $delivery->id]);
                }
                $registration->update(['status' => RegistrationStatus::Delivered]);
                $receipt = DeliveryReceipt::query()->create([
                    'delivery_id' => $delivery->id, 'receipt_uuid' => (string) Str::uuid(),
                    'registration_code_snapshot' => $registration->code,
                    'child_name_snapshot' => trim($registration->child->first_name.' '.$registration->child->last_name.' '.$registration->child->second_last_name),
                    'recipient_name_snapshot' => $recipientName, 'recipient_type' => $type,
                    'staff_name_snapshot' => $actor->name, 'delivered_at' => now(), 'items_snapshot' => $itemSnapshots,
                    'signature_storage_key' => $signaturePath, 'signature_mime_type' => $signature?->getMimeType(),
                    'signature_sha256' => $signature ? hash_file('sha256', $signature->getRealPath()) : null, 'created_by' => $actor->id, 'created_at' => now(),
                ]);
                $this->audit->record('delivery.created', $actor, $delivery, [
                    'registration_id' => $registration->id, 'item_count' => count($itemSnapshots),
                    'recipient_type' => $type->value, 'id_scan_format' => $scanEvidence['id_scan_format'] ?? null,
                ]);
                if ($subsidiary !== null) {
                    $this->audit->record('delivery.subsidiary_pickup', $actor, $delivery, [
                        'registration_id' => $registration->id, 'organization_id' => $representative['representative_organization_id'],
                    ]);
                }

                if ($photo !== null) {
                    $photoKeys[] = $this->evidence->uploadPhoto($actor, $delivery, $photo)->storage_key;
                }

                return $receipt;
            }, attempts: 3);
            if ($photoKeys !== []) {
                array_pop($photoKeys);
            }
            foreach ($photoKeys as $photoKey) {
                $this->storage->discardUnreferenced($photoKey);
            }

            return $result;
        } catch (\Throwable $exception) {
            foreach ($photoKeys as $photoKey) {
                $this->storage->discardUnreferenced($photoKey);
            }
            if ($exception instanceof ValidationException && isset($exception->errors()['authorization']) && $recipient instanceof DeliveryAuthorization) {
                DB::transaction(function () use ($recipient, $registration): void {
                    $authorization = DeliveryAuthorization::query()->lockForUpdate()->find($recipient->id);
                    if ($authorization && (int) $authorization->campaign_registration_id === (int) $registration->id
                        && ! $authorization->consumed_at && ! $authorization->revoked_at && ! $authorization->locked_at
                        && ! $authorization->hasExpired()) {
                        $attempts = min($authorization->failed_attempts + 1, $this->maxAuthorizationAttempts());
                        $authorization->update([
                            'failed_attempts' => $attempts,
                            'locked_at' => $attempts >= $this->maxAuthorizationAttempts() ? now() : null,
                            'code_hmac' => $attempts >= $this->maxAuthorizationAttempts() ? null : $authorization->code_hmac,
                        ]);
                    }
                });
            }
            $this->storage->discardUnreferenced($signaturePath);
            throw $exception;
        }
    }

    public function void(User $actor, User $approver, Delivery $delivery, string $reason): Delivery
    {
        $this->authorize($actor, 'deliveries.register');
        $this->authorize($approver, 'deliveries.void');
        if ($actor->is($approver) || trim($reason) === '') {
            throw ValidationException::withMessages(['approval' => 'Se requiere otro aprobador y un motivo de anulación.']);
        }

        return DB::transaction(function () use ($actor, $approver, $delivery, $reason): Delivery {
            MunicipalRegistrationReview::lock();
            $registration = CampaignRegistration::query()->lockForUpdate()->findOrFail($delivery->campaign_registration_id);
            $delivery = Delivery::query()->lockForUpdate()->with('items.assignment')->findOrFail($delivery->id);
            if ($delivery->status !== DeliveryStatus::Delivered) {
                throw ValidationException::withMessages(['delivery' => 'La entrega ya fue anulada.']);
            }
            foreach ($delivery->items as $item) {
                $assignment = ToyAssignment::query()->lockForUpdate()->findOrFail($item->toy_assignment_id);
                $balance = InventoryBalance::query()->lockForUpdate()->findOrFail($assignment->inventory_balance_id);
                $balance->increment('on_hand_quantity', $assignment->quantity);
                $balance->increment('reserved_quantity', $assignment->quantity);
                $assignment->update(['status' => AssignmentStatus::Reserved, 'delivered_at' => null]);
                $original = InventoryMovement::query()->where('delivery_id', $delivery->id)->where('toy_assignment_id', $assignment->id)->where('movement_type', InventoryMovementType::Delivery)->firstOrFail();
                $this->inventory->movement($actor, $balance->fresh(), InventoryMovementType::DeliveryReversal, $assignment->quantity, $assignment->quantity, ['toy_assignment_id' => $assignment->id, 'delivery_id' => $delivery->id, 'reversal_of_movement_id' => $original->id, 'reason' => trim($reason)]);
            }
            $delivery->update(['status' => DeliveryStatus::Voided, 'voided_by' => $actor->id, 'void_approved_by' => $approver->id, 'voided_at' => now(), 'void_reason' => trim($reason)]);
            $registration->update(['status' => RegistrationStatus::ToyAssigned]);
            $this->audit->record('delivery.voided', $actor, $delivery, ['approved_by' => $approver->id]);

            return $delivery;
        }, attempts: 3);
    }

    private function resolveRecipient(CampaignRegistration $registration, Guardian|DeliveryAuthorization $recipient, ?string $code, ?string $recipientRut): array
    {
        if ($recipient instanceof Guardian) {
            $recipient = Guardian::query()->lockForUpdate()->findOrFail($recipient->id);
            $guardianLink = $registration->child->guardians()
                ->whereKey($recipient->id)
                ->wherePivotNull('ended_at')
                ->wherePivot('authorized_to_collect', true)
                ->first();
            if (! $recipient->is_active || ! $guardianLink) {
                throw ValidationException::withMessages(['recipient' => 'El apoderado no está autorizado para retirar.']);
            }
            if ($recipient->without_run) {
                throw ValidationException::withMessages(['recipient' => 'El adulto responsable no tiene RUN: la entrega debe hacerse como retiro subsidiario.']);
            }
            if ($recipientRut !== null && ! hash_equals($recipient->rut_hmac, $this->rutProtection->lookupHash($recipientRut))) {
                throw ValidationException::withMessages(['recipient_rut' => 'El RUT no coincide con el apoderado autorizado.']);
            }

            return [DeliveryRecipientType::Guardian, $recipient, $guardianLink->pivot->id, null, trim($recipient->first_name.' '.$recipient->last_name.' '.$recipient->second_last_name)];
        }

        $authorization = DeliveryAuthorization::query()->whereKey($recipient->id)->lockForUpdate()->first();
        $expiredCode = $authorization?->method === AuthorizationMethod::OneTimeCode
            && (! $authorization->expires_at || $authorization->hasExpired());
        if (! $authorization || $authorization->campaign_registration_id !== $registration->id || $authorization->revoked_at || $authorization->consumed_at || $expiredCode || $authorization->locked_at !== null || $authorization->failed_attempts >= $this->maxAuthorizationAttempts()) {
            throw ValidationException::withMessages(['authorization' => 'La autorizacion no es valida.']);
        }
        if (($authorization->method === AuthorizationMethod::OneTimeCode && (! $code || ! $this->authorizations->matchesCode($authorization, $code)))
            || ! $recipientRut
            || ! $this->authorizations->matchesRecipientRut($authorization, $recipientRut)) {
            throw ValidationException::withMessages(['authorization' => 'La autorizacion no es valida.']);
        }
        $authorization->update(['consumed_at' => now(), 'code_hmac' => null]);

        return [DeliveryRecipientType::AuthorizedThirdParty, null, null, $authorization, $authorization->authorized_person_name];
    }

    /** El RUN leído de la cédula debe coincidir con el RUT de quien retira; se guarda solo una huella del código. */
    private function verifyIdScan(array $idScan, ?string $expectedRut): array
    {
        $run = IdCardScan::run($idScan['format'], $idScan['payload']);
        if ($expectedRut === null || ! hash_equals($this->rutProtection->lookupHash($expectedRut), $this->rutProtection->lookupHash($run))) {
            throw ValidationException::withMessages(['id_scan_payload' => 'La cédula escaneada no corresponde a la persona que retira.']);
        }

        return ['id_scan_format' => $idScan['format'], 'id_scan_sha256' => hash('sha256', $idScan['payload']), 'id_scanned_at' => now()];
    }

    /** CR-07: el representante debe pertenecer a una junta de vecinos activa vinculada a la inscripción o al territorio del punto. */
    private function subsidiaryFields(CampaignRegistration $registration, array $subsidiary): array
    {
        $justification = trim($subsidiary['justification']);
        $name = trim($subsidiary['name']);
        if (mb_strlen($justification) < 15 || $name === '') {
            throw ValidationException::withMessages(['subsidiary_justification' => 'El retiro subsidiario requiere una justificación de al menos 15 caracteres.']);
        }
        $organization = Organization::query()->find($subsidiary['organization_id']);
        $sectorId = $registration->deliveryPoint()->value('sector_id');
        if (! $organization || ! $organization->is_active || $organization->type !== 'junta_vecinos'
            || ((int) $organization->id !== (int) $registration->organization_id && (int) $organization->sector_id !== (int) $sectorId)) {
            throw ValidationException::withMessages(['representative_organization_id' => 'Selecciona una junta de vecinos activa del territorio de la inscripción.']);
        }
        $rut = $this->rutProtection->protect($subsidiary['rut']);

        return [
            'subsidiary_justification' => $justification, 'representative_name' => $name,
            'representative_rut_ciphertext' => $rut['ciphertext'], 'representative_rut_hmac' => $rut['hmac'],
            'representative_organization_id' => $organization->id, 'representative_signed_at' => now(),
        ];
    }

    private function maxAuthorizationAttempts(): int
    {
        return max(1, min((int) config('services.delivery_authorization_max_attempts', 5), 5));
    }

    private function authorize(User $actor, string $permission): void
    {
        if (! $actor->can($permission)) {
            throw ValidationException::withMessages(['authorization' => 'No tienes autorización para esta operación.']);
        }
    }
}

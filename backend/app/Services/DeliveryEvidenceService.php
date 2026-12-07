<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use App\Models\DeliveryEvidence;
use App\Models\DeliveryReceipt;
use App\Models\User;
use App\Support\RoleNames;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Psr\Http\Message\StreamInterface;

class DeliveryEvidenceService
{
    public function __construct(
        private readonly ActivityLogger $audit,
        private readonly DeliveryEvidenceStorage $storage,
    ) {}

    public function uploadPhoto(User $actor, Delivery $delivery, UploadedFile $photo): DeliveryEvidence
    {
        $this->authorize($actor, $delivery, 'upload');
        $mime = $photo->getMimeType();
        if (! $photo->isValid() || ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
            || ! $photo->getSize() || $photo->getSize() > 5 * 1024 * 1024) {
            throw ValidationException::withMessages(['photo' => 'El archivo debe ser una imagen JPEG, PNG o WebP de hasta 5 MB.']);
        }

        $path = $photo->getRealPath();
        $dimensions = $path ? @getimagesize($path) : false;
        if (! $dimensions || $dimensions['mime'] !== $mime || $dimensions[0] * $dimensions[1] > 24_000_000
            || ! extension_loaded('gd') || @imagecreatefromstring((string) file_get_contents($path)) === false) {
            throw ValidationException::withMessages(['photo' => 'Adjunta una imagen válida de hasta 24 megapíxeles.']);
        }

        $key = $this->storage->put($photo, 'delivery-evidence', $mime);
        if (! $key) {
            throw ValidationException::withMessages(['photo' => 'No fue posible guardar la evidencia privada.']);
        }

        try {
            return DB::transaction(function () use ($actor, $delivery, $photo, $key, $mime): DeliveryEvidence {
                $delivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);
                $this->authorize($actor, $delivery, 'upload');
                if ($delivery->status !== DeliveryStatus::Delivered) {
                    throw ValidationException::withMessages(['delivery' => 'Solo se puede agregar evidencia a una entrega vigente.']);
                }

                $evidence = $delivery->evidence()->create([
                    'storage_key' => $key,
                    'sha256' => hash_file('sha256', $photo->getRealPath()),
                    'mime_type' => $mime,
                    'size_bytes' => $photo->getSize(),
                    'uploaded_by' => $actor->id,
                    'created_at' => now(),
                ]);
                $this->audit->record('delivery.photo_uploaded', $actor, $evidence, ['delivery_id' => $delivery->id]);

                return $evidence;
            }, attempts: 3);
        } catch (\Throwable $exception) {
            $this->storage->discardUnreferenced($key);
            throw $exception;
        }
    }

    public function receipt(User $actor, Delivery $delivery): DeliveryReceipt
    {
        $this->authorize($actor, $delivery, 'view');
        $receipt = DeliveryReceipt::query()->where('delivery_id', $delivery->id)->firstOrFail();
        $this->audit->record('delivery.receipt_viewed', $actor, $receipt, ['delivery_id' => $delivery->id]);

        return $receipt;
    }

    public function signature(User $actor, Delivery $delivery): array
    {
        $this->authorize($actor, $delivery, 'download');
        $receipt = DeliveryReceipt::query()->where('delivery_id', $delivery->id)->firstOrFail();
        abort_unless($receipt->signature_storage_key, 404);
        $stream = $this->privateObject($receipt->signature_storage_key);
        $this->audit->record('delivery.signature_downloaded', $actor, $receipt, ['delivery_id' => $delivery->id]);

        return [$stream, $receipt->signature_mime_type];
    }

    public function photos(User $actor, Delivery $delivery)
    {
        $this->authorize($actor, $delivery, 'download');

        return $delivery->evidence()->select(['id', 'mime_type', 'created_at'])->orderByDesc('id')->paginate(20);
    }

    public function photo(User $actor, DeliveryEvidence $evidence): array
    {
        $delivery = $evidence->delivery()->firstOrFail();
        $this->authorize($actor, $delivery, 'download');
        $stream = $this->privateObject($evidence->storage_key);
        $this->audit->record('delivery.photo_downloaded', $actor, $evidence, ['delivery_id' => $delivery->id]);

        return [$stream, $evidence->mime_type];
    }

    private function authorize(User $actor, Delivery $delivery, string $operation): void
    {
        $administrator = $actor->hasRole(RoleNames::ADMINISTRATOR, 'web');
        $coordinator = $actor->hasRole(RoleNames::COORDINATOR, 'web');
        $manager = $actor->hasRole(RoleNames::MANAGER, 'web');
        $delivererAtPoint = $actor->isPointDeliverer() && $actor->canDeliverAt($delivery->registration->delivery_point_id);

        $allowed = match ($operation) {
            'view' => $administrator
                || ($coordinator && $actor->can('deliveries.receipts.view'))
                || ($delivererAtPoint && $actor->can('deliveries.receipts.view_own')),
            'download' => $administrator
                || ($coordinator && $actor->can('deliveries.evidence.download'))
                || ($delivererAtPoint && $actor->can('deliveries.evidence.download_own')),
            'upload' => $administrator
                || ($manager && $actor->can('deliveries.evidence.upload'))
                || ($delivererAtPoint && $actor->can('deliveries.evidence.upload_own')),
            default => false,
        };

        if (! $allowed) {
            $this->audit->record('delivery.evidence_access_denied', $actor, $delivery, ['operation' => $operation]);
            abort(404);
        }
    }

    private function privateObject(string $key): StreamInterface
    {
        return $this->storage->read($key)
            ?? throw ValidationException::withMessages(['evidence' => 'El archivo privado no está disponible.']);
    }
}

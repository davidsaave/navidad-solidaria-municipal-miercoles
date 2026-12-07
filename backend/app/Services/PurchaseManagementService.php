<?php

namespace App\Services;

use App\Enums\PurchaseStatus;
use App\Models\Purchase;
use App\Models\PurchaseReceipt;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class PurchaseManagementService
{
    public function __construct(
        private readonly PurchasePricingService $pricing,
        private readonly PurchaseReceivingService $receiving,
        private readonly ActivityLogger $audit,
    ) {}

    public function save(User $actor, ?Purchase $purchase, array $data): Purchase
    {
        return DB::transaction(function () use ($actor, $purchase, $data): Purchase {
            $record = $purchase
                ? Purchase::query()->lockForUpdate()->findOrFail($purchase->id)
                : new Purchase(['created_by' => $actor->id, 'status' => PurchaseStatus::Draft]);
            if ($record->status !== PurchaseStatus::Draft || ($record->exists && $record->receipts()->exists())) {
                throw new ConflictHttpException('Solo se pueden editar compras planificadas sin recepciones.');
            }
            $event = $record->exists ? 'purchase.updated' : 'purchase.created';
            $record->fill(array_intersect_key($data, array_flip(['campaign_id', 'supplier_id', 'document_reference', 'notes'])))->save();
            if (isset($data['items'])) {
                $record->items()->delete();
                foreach ($data['items'] as $item) {
                    $record->items()->create([
                        'toy_id' => $item['toy_id'], 'ordered_quantity' => $item['ordered_quantity'],
                    ] + $this->pricing->priceItem($item));
                }
            }
            $this->audit->record($event, $actor, $record);

            return $record;
        }, attempts: 3);
    }

    public function transition(User $actor, Purchase $purchase, PurchaseStatus $next): Purchase
    {
        return DB::transaction(function () use ($actor, $purchase, $next): Purchase {
            $record = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);
            $current = $record->status;
            $allowed = match ($next) {
                PurchaseStatus::Ordered => $current === PurchaseStatus::Draft && $record->items()->exists(),
                PurchaseStatus::Cancelled => in_array($current, [PurchaseStatus::Draft, PurchaseStatus::Ordered], true),
                default => false,
            };
            if (! $allowed || $record->receipts()->exists()) {
                throw new ConflictHttpException('La compra no permite ese cambio de estado.');
            }
            $changes = ['status' => $next];
            if ($next === PurchaseStatus::Ordered) {
                $changes['ordered_on'] = now()->toDateString();
            }
            $record->update($changes);
            $this->audit->record('purchase.status_changed', $actor, $record, ['from' => $current->value, 'to' => $next->value]);

            return $record;
        }, attempts: 3);
    }

    public function receive(User $actor, Purchase $purchase, array $data): PurchaseReceipt
    {
        return DB::transaction(function () use ($actor, $purchase, $data): PurchaseReceipt {
            $record = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);
            $reference = trim($data['document_reference']);
            if ($record->receipts()->whereRaw('lower(document_reference) = lower(?)', [$reference])->exists()) {
                throw new ConflictHttpException('Ya se registró una recepción con esa referencia en la compra.');
            }
            if (! in_array($record->status, [PurchaseStatus::Ordered, PurchaseStatus::PartialReceipt], true)) {
                throw new ConflictHttpException('La compra no admite nuevas recepciones.');
            }
            $lines = collect($data['items'])->keyBy('purchase_item_id');
            $items = $record->items()->whereIn('id', $lines->keys())->orderBy('toy_id')->get();
            if ($items->count() !== $lines->count()) {
                throw ValidationException::withMessages(['items' => 'Todos los artículos deben pertenecer a la compra.']);
            }
            $receipt = $record->receipts()->create([
                'delivery_point_id' => $data['delivery_point_id'], 'document_reference' => $reference,
                'received_by' => $actor->id, 'received_at' => now(),
            ]);
            foreach ($items as $item) {
                $received = $receipt->items()->create([
                    'purchase_id' => $record->id, 'purchase_item_id' => $item->id, 'quantity' => $lines[$item->id]['quantity'],
                ]);
                $this->receiving->post($actor, $received);
            }

            return $receipt;
        }, attempts: 3);
    }
}

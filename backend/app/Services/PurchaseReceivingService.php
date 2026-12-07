<?php

namespace App\Services;

use App\Enums\InventoryMovementType;
use App\Enums\PurchaseStatus;
use App\Models\InventoryBalance;
use App\Models\Purchase;
use App\Models\PurchaseReceiptItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseReceivingService
{
    public function __construct(private readonly InventoryService $inventory, private readonly ActivityLogger $audit) {}

    public function post(User $actor, PurchaseReceiptItem $receiptItem): PurchaseReceiptItem
    {
        if (! $actor->can('purchases.manage')) {
            throw ValidationException::withMessages(['authorization' => 'No tienes autorización para registrar recepciones.']);
        }

        return DB::transaction(function () use ($actor, $receiptItem): PurchaseReceiptItem {
            $purchase = Purchase::query()->lockForUpdate()->findOrFail($receiptItem->purchase_id);
            $receiptItem = PurchaseReceiptItem::query()->lockForUpdate()->findOrFail($receiptItem->id);
            if ($receiptItem->posted_at) {
                throw ValidationException::withMessages(['receipt' => 'Esta recepción ya fue contabilizada.']);
            }
            $receipt = $receiptItem->receipt()->firstOrFail();
            $item = $receiptItem->purchaseItem()->lockForUpdate()->firstOrFail();
            if ((int) $receipt->purchase_id !== (int) $item->purchase_id
                || (int) $receiptItem->purchase_id !== (int) $item->purchase_id
                || (int) $purchase->id !== (int) $item->purchase_id) {
                throw ValidationException::withMessages(['receipt' => 'La línea recibida no pertenece a la compra del comprobante.']);
            }
            if (! in_array($purchase->status, [PurchaseStatus::Ordered, PurchaseStatus::PartialReceipt], true)
                || $item->received_quantity + $receiptItem->quantity > $item->ordered_quantity) {
                throw ValidationException::withMessages(['quantity' => 'La recepción excede lo ordenado o la compra no admite recepción.']);
            }

            DB::table('inventory_balances')->insertOrIgnore([
                'toy_id' => $item->toy_id,
                'delivery_point_id' => $receipt->delivery_point_id,
                'on_hand_quantity' => 0,
                'reserved_quantity' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $balance = InventoryBalance::query()
                ->where('toy_id', $item->toy_id)
                ->where('delivery_point_id', $receipt->delivery_point_id)
                ->lockForUpdate()
                ->firstOrFail();
            $balance->increment('on_hand_quantity', $receiptItem->quantity);
            $item->increment('received_quantity', $receiptItem->quantity);
            $receiptItem->update(['posted_at' => now()]);
            $purchase->update(['status' => $purchase->items()->whereColumn('received_quantity', '<', 'ordered_quantity')->exists() ? PurchaseStatus::PartialReceipt : PurchaseStatus::Received]);

            $this->inventory->movement($actor, $balance->fresh(), InventoryMovementType::Receipt, $receiptItem->quantity, 0, ['purchase_receipt_item_id' => $receiptItem->id]);
            $this->audit->record('purchase.receipt_posted', $actor, $receiptItem, ['quantity' => $receiptItem->quantity, 'purchase_id' => $purchase->id]);

            return $receiptItem;
        }, attempts: 3);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseItem extends Model
{
    protected $fillable = [
        'purchase_id', 'toy_id', 'ordered_quantity', 'received_quantity', 'unit_net_price_clp',
        'vat_rate_basis_points', 'unit_vat_clp', 'unit_total_clp', 'price_basis',
    ];

    protected function casts(): array
    {
        return [
            'ordered_quantity' => 'integer', 'received_quantity' => 'integer',
            'unit_net_price_clp' => 'integer', 'vat_rate_basis_points' => 'integer',
            'unit_vat_clp' => 'integer', 'unit_total_clp' => 'integer',
        ];
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function toy(): BelongsTo
    {
        return $this->belongsTo(Toy::class);
    }

    public function receiptItems(): HasMany
    {
        return $this->hasMany(PurchaseReceiptItem::class);
    }
}

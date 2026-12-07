<?php

namespace App\Services;

use Brick\Math\BigInteger;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\ValidationException;

class PurchasePricingService
{
    private const MAX_UNIT_NET_PRICE_CLP = 900_000_000_000_000;

    private const VAT_RATE_BASIS_POINTS = 1900;

    public function withAggregatedAmounts(Builder $query): Builder
    {
        return $query->selectRaw('coalesce(sum(ordered_quantity::numeric * unit_net_price_clp), 0)::text as subtotal_clp')
            ->selectRaw('coalesce(sum(ordered_quantity::numeric * unit_vat_clp), 0)::text as vat_clp')
            ->selectRaw('coalesce(sum(ordered_quantity::numeric * unit_total_clp), 0)::text as total_clp')
            ->selectRaw('coalesce(sum(received_quantity::numeric * unit_total_clp), 0)::text as received_total_clp');
    }

    public function priceItem(array $item): array
    {
        $price = $item['price_basis'] === 'gross'
            ? $this->fromGross($item['unit_price_clp'])
            : $this->calculate($item['unit_price_clp']);

        return $price + ['price_basis' => $item['price_basis']];
    }

    public function quote(array $items): array
    {
        $subtotal = BigInteger::zero();
        $vat = BigInteger::zero();
        foreach ($items as $item) {
            $price = $this->priceItem($item);
            $quantity = (int) $item['ordered_quantity'];
            $subtotal = $subtotal->plus(BigInteger::of($price['unit_net_price_clp'])->multipliedBy($quantity));
            $vat = $vat->plus(BigInteger::of($price['unit_vat_clp'])->multipliedBy($quantity));
        }

        return ['subtotal_clp' => (string) $subtotal, 'vat_clp' => (string) $vat, 'total_clp' => (string) $subtotal->plus($vat)];
    }

    public function fromGross(int $gross): array
    {
        if ($gross < 0 || $gross > 1_071_000_000_000_000) {
            throw ValidationException::withMessages(['unit_price_clp' => 'El precio CLP está fuera del rango permitido.']);
        }

        $net = intdiv($gross * 100 + 59, 119);

        return [
            'unit_net_price_clp' => $net,
            'vat_rate_basis_points' => self::VAT_RATE_BASIS_POINTS,
            'unit_vat_clp' => $gross - $net,
            'unit_total_clp' => $gross,
        ];
    }

    public function calculate(int $unitNetPriceClp, int $vatRateBasisPoints = self::VAT_RATE_BASIS_POINTS): array
    {
        if ($unitNetPriceClp < 0 || $unitNetPriceClp > self::MAX_UNIT_NET_PRICE_CLP) {
            throw ValidationException::withMessages(['unit_net_price_clp' => 'El precio CLP está fuera del rango permitido.']);
        }

        if ($vatRateBasisPoints !== self::VAT_RATE_BASIS_POINTS) {
            throw ValidationException::withMessages(['vat_rate_basis_points' => 'La tasa de IVA aplicable debe ser 19 %.']);
        }

        $unitVatClp = intdiv(($unitNetPriceClp * $vatRateBasisPoints) + 5000, 10000);

        return [
            'unit_net_price_clp' => $unitNetPriceClp,
            'vat_rate_basis_points' => $vatRateBasisPoints,
            'unit_vat_clp' => $unitVatClp,
            'unit_total_clp' => $unitNetPriceClp + $unitVatClp,
        ];
    }
}

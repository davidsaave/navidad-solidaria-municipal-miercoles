<?php

namespace App\Http\Controllers\Api;

use App\Enums\InventoryMovementType;
use App\Http\Controllers\Controller;
use App\Models\InventoryBalance;
use App\Models\InventoryMovement;
use App\Services\InventoryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InventoryController extends Controller
{
    public function balances(Request $request)
    {
        $filters = $this->filters($request);

        return $this->balanceQuery($filters)->paginate($filters['per_page'] ?? 20)->through($this->balanceData(...));
    }

    public function alerts(Request $request)
    {
        $filters = $this->filters($request, ['status' => ['sometimes', Rule::in(['out', 'low'])]]);
        $query = $this->balanceQuery($filters);
        if (($filters['status'] ?? null) === 'out') {
            $query->whereColumn('on_hand_quantity', 'reserved_quantity');
        } elseif (($filters['status'] ?? null) === 'low') {
            $query->whereRaw('on_hand_quantity - reserved_quantity BETWEEN 1 AND minimum_quantity');
        } else {
            $query->whereRaw('on_hand_quantity - reserved_quantity <= minimum_quantity');
        }

        return $query->paginate($filters['per_page'] ?? 20)->through($this->balanceData(...));
    }

    public function movements(Request $request)
    {
        $filters = $this->filters($request, [
            'movement_type' => ['sometimes', Rule::enum(InventoryMovementType::class)],
        ]);
        $query = InventoryMovement::query()->with(['inventoryBalance.toy:id,sku,name', 'inventoryBalance.deliveryPoint:id,code,name', 'actor:id,name']);
        $this->filterPair($query, $filters, 'inventoryBalance');
        if (isset($filters['movement_type'])) {
            $query->where('movement_type', $filters['movement_type']);
        }

        return $query->orderByDesc('occurred_at')->orderByDesc('id')->paginate($filters['per_page'] ?? 20);
    }

    public function storeMovement(Request $request, InventoryService $inventory)
    {
        $data = $request->validate($this->pairRules() + [
            'operation' => ['required', Rule::in(['entry', 'exit', 'adjustment'])],
            'quantity' => ['required', 'integer', 'between:-2147483647,2147483647', 'not_in:0'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $quantity = (int) $data['quantity'];
        if ($data['operation'] !== 'adjustment' && $quantity < 1) {
            throw ValidationException::withMessages(['quantity' => 'Indica una cantidad positiva para entradas y salidas.']);
        }
        $delta = $data['operation'] === 'exit' ? -$quantity : $quantity;
        $movement = $inventory->adjust($request->user(), $data['toy_id'], $data['delivery_point_id'], $delta, $data['reason']);

        return response()->json(['data' => $movement->load('actor:id,name')], 201);
    }

    public function setMinimum(Request $request, InventoryService $inventory)
    {
        $data = $request->validate($this->pairRules() + ['minimum_quantity' => ['required', 'integer', 'between:0,2147483647']]);
        $balance = $inventory->setMinimum($request->user(), $data['toy_id'], $data['delivery_point_id'], $data['minimum_quantity']);

        return response()->json(['data' => $this->balanceData($balance)]);
    }

    private function pairRules(): array
    {
        return [
            'toy_id' => ['required', 'integer', 'exists:toys,id'],
            'delivery_point_id' => ['required', 'integer', 'exists:delivery_points,id'],
        ];
    }

    private function filters(Request $request, array $extra = []): array
    {
        return $request->validate($extra + [
            'toy_id' => ['sometimes', 'integer', 'min:1'],
            'delivery_point_id' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
    }

    private function balanceQuery(array $filters): Builder
    {
        $query = InventoryBalance::query()->with(['toy:id,sku,name,is_active', 'deliveryPoint:id,code,name,is_active']);
        $this->filterPair($query, $filters);

        return $query->orderBy('delivery_point_id')->orderBy('toy_id');
    }

    private function filterPair(Builder $query, array $filters, ?string $relation = null): void
    {
        $pair = array_intersect_key($filters, $this->pairRules());
        foreach ($pair as $field => $value) {
            if ($relation) {
                $query->whereRelation($relation, $field, $value);
            } else {
                $query->where($field, $value);
            }
        }
    }

    private function balanceData(InventoryBalance $balance): array
    {
        $status = match (true) {
            $balance->available_quantity === 0 => 'out',
            $balance->available_quantity <= $balance->minimum_quantity => 'low',
            default => 'ok',
        };

        return $balance->toArray() + ['stock_status' => $status];
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Enums\PurchaseStatus;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReceipt;
use App\Services\PurchaseManagementService;
use App\Services\PurchasePricingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PurchaseController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'campaign_id' => ['sometimes', 'integer', 'min:1'],
            'supplier_id' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', Rule::enum(PurchaseStatus::class)],
            'search' => ['nullable', 'string', 'max:180'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $query = $this->query();
        foreach (['campaign_id', 'supplier_id', 'status'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['search'])) {
            $term = '%'.$filters['search'].'%';
            $query->where(fn ($query) => $query->whereLike('document_reference', $term)
                ->orWhereHas('supplier', fn ($supplier) => $supplier->whereLike('legal_name', $term)));
        }

        return $query->orderByDesc('id')->paginate($filters['per_page'] ?? 20)->through($this->data(...));
    }

    public function show(Purchase $purchase)
    {
        return $this->detail($purchase);
    }

    public function store(Request $request, PurchaseManagementService $service)
    {
        return $this->detail($this->save($request, $service, null), 201);
    }

    public function update(Request $request, Purchase $purchase, PurchaseManagementService $service)
    {
        return $this->detail($this->save($request, $service, $purchase));
    }

    private function save(Request $request, PurchaseManagementService $service, ?Purchase $purchase): Purchase
    {
        $required = $purchase ? ['sometimes', 'required'] : ['required'];
        $data = $request->validate([
            'campaign_id' => [...$required, 'integer', 'exists:campaigns,id'],
            'supplier_id' => [...$required, 'integer', 'exists:suppliers,id'],
            'document_reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ] + $this->itemRules($required));

        return $this->persist(fn () => $service->save($request->user(), $purchase, $data));
    }

    public function items(Purchase $purchase)
    {
        return response()->json(['data' => $purchase->items()->with('toy:id,name,sku')->orderBy('id')->get()]);
    }

    public function replaceItems(Request $request, Purchase $purchase, PurchaseManagementService $service)
    {
        $data = $request->validate($this->itemRules(['required']));
        $record = $this->persist(fn () => $service->save($request->user(), $purchase, $data));

        return $this->detail($record);
    }

    public function status(Request $request, Purchase $purchase, PurchaseManagementService $service)
    {
        $data = $request->validate(['status' => ['required', Rule::enum(PurchaseStatus::class)]]);

        return $this->detail($service->transition($request->user(), $purchase, PurchaseStatus::from($data['status'])));
    }

    public function receipts(Request $request, Purchase $purchase)
    {
        $filters = $request->validate(['per_page' => ['sometimes', 'integer', 'between:1,100']]);

        return $purchase->receipts()->with($this->receiptRelations())->orderByDesc('id')->paginate($filters['per_page'] ?? 20);
    }

    public function receipt(Purchase $purchase, int $receipt)
    {
        return response()->json(['data' => $purchase->receipts()->with($this->receiptRelations())->findOrFail($receipt)]);
    }

    public function storeReceipt(Request $request, Purchase $purchase, PurchaseManagementService $service)
    {
        $data = $request->validate([
            'delivery_point_id' => ['required', 'integer', 'exists:delivery_points,id'],
            'document_reference' => ['required', 'string', 'max:100'],
            'items' => ['required', 'array', 'list', 'between:1,100'],
            'items.*.purchase_item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'between:1,2147483647'],
        ]);
        $receipt = $this->persist(fn () => $service->receive($request->user(), $purchase, $data));

        return response()->json(['data' => $receipt->load($this->receiptRelations())], 201);
    }

    public function summary(Campaign $campaign, PurchasePricingService $pricing)
    {
        $query = PurchaseItem::query()->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->where('purchases.campaign_id', $campaign->id)
            ->where('purchases.status', '!=', PurchaseStatus::Cancelled->value)
            ->select('purchases.status')->groupBy('purchases.status')->orderBy('purchases.status')->toBase();
        $groups = $pricing->withAggregatedAmounts($query)->get();

        return response()->json(['data' => ['campaign' => $campaign->only(['id', 'name', 'year']), 'groups' => $groups]]);
    }

    public function quote(Request $request, PurchasePricingService $pricing)
    {
        $data = $request->validate($this->priceRules(['required']));

        return response()->json(['data' => $pricing->quote($data['items'])]);
    }

    private function itemRules(array $required): array
    {
        return $this->priceRules($required) + [
            'items.*.toy_id' => ['required', 'integer', 'distinct', 'exists:toys,id'],
        ];
    }

    private function priceRules(array $required): array
    {
        return [
            'items' => [...$required, 'array', 'list', 'between:1,100'],
            'items.*.ordered_quantity' => ['required', 'integer', 'between:1,2147483647'],
            'items.*.unit_price_clp' => ['required', 'integer', 'between:0,1071000000000000'],
            'items.*.price_basis' => ['required', Rule::in(['net', 'gross'])],
        ];
    }

    private function persist(callable $operation): Purchase|PurchaseReceipt
    {
        try {
            return $operation();
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23503') {
                throw $exception;
            }
            throw ValidationException::withMessages(['references' => 'Una referencia seleccionada ya no está disponible.']);
        }
    }

    private function query(): Builder
    {
        return Purchase::query()->with(['campaign:id,name,year', 'supplier:id,legal_name'])
            ->withSum('items as subtotal_clp', DB::raw('ordered_quantity::numeric * unit_net_price_clp'))
            ->withSum('items as vat_clp', DB::raw('ordered_quantity::numeric * unit_vat_clp'))
            ->withSum('items as total_clp', DB::raw('ordered_quantity::numeric * unit_total_clp'));
    }

    private function detail(Purchase $purchase, int $status = 200)
    {
        $record = $this->query()->with(['items' => fn ($query) => $query->with('toy:id,name,sku')->orderBy('id')])->findOrFail($purchase->id);

        return response()->json(['data' => $this->data($record)], $status);
    }

    private function data(Purchase $purchase): array
    {
        $data = $purchase->toArray();
        foreach (['subtotal_clp', 'vat_clp', 'total_clp'] as $field) {
            $data[$field] = (string) ($data[$field] ?? 0);
        }

        return $data;
    }

    private function receiptRelations(): array
    {
        return ['deliveryPoint:id,name', 'receiver:id,name', 'items.purchaseItem.toy:id,name,sku'];
    }
}

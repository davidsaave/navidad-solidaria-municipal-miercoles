<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Services\ActivityLogger;
use App\Services\SensitiveDataEncryptionService;
use App\Services\SupplierRegistrationService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupplierController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:180'],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        return Supplier::query()->select(['id', 'legal_name', 'is_active'])->withCount('purchases')
            ->when(isset($filters['search']), fn ($query) => $query->whereLike('legal_name', '%'.$filters['search'].'%'))
            ->when(isset($filters['is_active']), fn ($query) => $query->where('is_active', $filters['is_active']))
            ->orderBy('legal_name')->orderBy('id')->paginate($filters['per_page'] ?? 20);
    }

    public function show(Supplier $supplier, SensitiveDataEncryptionService $encryption)
    {
        return response()->json(['data' => $this->detail($supplier, $encryption)], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function store(Request $request, SupplierRegistrationService $suppliers, SensitiveDataEncryptionService $encryption)
    {
        $supplier = $suppliers->create($request->user(), $request->all());

        return response()->json(['data' => $this->detail($supplier, $encryption)], 201, ['Cache-Control' => 'private, no-store']);
    }

    public function update(Request $request, Supplier $supplier, SupplierRegistrationService $suppliers, SensitiveDataEncryptionService $encryption)
    {
        $supplier = $suppliers->update($request->user(), $supplier, $request->all());

        return $this->show($supplier, $encryption);
    }

    public function destroy(Request $request, Supplier $supplier, ActivityLogger $audit)
    {
        try {
            DB::transaction(function () use ($request, $supplier, $audit): void {
                $supplier->delete();
                $audit->record('supplier.deleted', $request->user(), $supplier);
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23503') {
                throw $exception;
            }

            return response()->json(['message' => 'El proveedor tiene compras relacionadas. Puedes desactivarlo.'], 409);
        }

        return response()->noContent();
    }

    private function detail(Supplier $supplier, SensitiveDataEncryptionService $encryption): array
    {
        return $supplier->loadCount('purchases')->toArray() + [
            'has_rut' => $supplier->rut_hmac !== null,
            'contact_email' => $encryption->decrypt($supplier->contact_email_ciphertext),
            'contact_phone' => $encryption->decrypt($supplier->contact_phone_ciphertext),
        ];
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Toy;
use App\Models\ToyCategory;
use App\Services\InventoryService;
use App\Support\RoleNames;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class ToyCatalogController extends Controller
{
    private const STOCK_PAGE_SIZE = 25;

    public function categories(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'], 'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        return ToyCategory::query()->withCount(['toys', 'children'])
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->whereLike('name', '%'.$search.'%'))
            ->when(isset($filters['is_active']), fn ($query) => $query->where('is_active', $filters['is_active']))
            ->orderBy('name')->orderBy('id')->paginate($filters['per_page'] ?? 20);
    }

    public function category(ToyCategory $category)
    {
        return response()->json(['data' => $category->loadCount(['toys', 'children'])]);
    }

    public function storeCategory(Request $request)
    {
        return $this->saveCategory($request, new ToyCategory);
    }

    public function updateCategory(Request $request, ToyCategory $category)
    {
        return $this->saveCategory($request, $category);
    }

    private function saveCategory(Request $request, ToyCategory $category)
    {
        $name = Rule::unique('toy_categories')->where('parent_id', $category->parent_id)->ignore($category->id);
        $data = $request->validate([
            'name' => [$category->exists ? 'sometimes' : 'required', 'required', 'string', 'max:120', $name],
            'description' => ['nullable', 'string', 'max:500'], 'is_active' => ['sometimes', 'boolean'],
        ]);
        $status = $category->exists ? 200 : 201;
        try {
            DB::transaction(fn () => $category->fill($data)->save());
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }
            throw ValidationException::withMessages(['name' => 'Ya existe una categoría con ese nombre.']);
        }

        return response()->json(['data' => $category->refresh()->loadCount(['toys', 'children'])], $status);
    }

    public function deleteCategory(ToyCategory $category)
    {
        return $this->deleteUnused($category);
    }

    public function createWithStock(Request $request, InventoryService $inventory)
    {
        abort_unless($request->user()->hasRole(RoleNames::ADMINISTRATOR, 'web'), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'sku' => ['required', 'string', 'max:64'],
            'quantity' => ['required', 'integer', 'between:1,2147483647'],
        ], [
            'name.required' => 'El nombre del juguete es obligatorio.',
            'sku.required' => 'El código SKU es obligatorio.',
            'quantity.required' => 'La cantidad es obligatoria.',
            'quantity.integer' => 'La cantidad debe ser un número entero.',
            'quantity.between' => 'La cantidad debe ser mayor que cero y estar dentro del rango permitido.',
        ]);

        try {
            $toy = DB::transaction(function () use ($request, $inventory, $data): Toy {
                $toy = Toy::query()->create(['name' => $data['name'], 'sku' => $data['sku']]);
                $inventory->receiveCentral($request->user(), $toy, $data['quantity']);

                return $toy;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = Toy::query()->where('sku', $data['sku'])->first(['id', 'name', 'sku']);
            if ($existing === null) {
                throw $exception;
            }

            return response()->json(['message' => 'El SKU ya está registrado.', 'data' => $existing], 409);
        }

        $preceding = Toy::query()->where('name', '<', $toy->name)
            ->orWhere(fn ($query) => $query->where('name', $toy->name)->where('id', '<', $toy->id))->count();

        return response()->json([
            'data' => $toy->only(['id', 'name', 'sku']),
            'page' => intdiv($preceding, self::STOCK_PAGE_SIZE) + 1,
        ], 201);
    }

    public function replenish(Request $request, Toy $toy, InventoryService $inventory)
    {
        abort_unless($request->user()->hasRole(RoleNames::ADMINISTRATOR, 'web'), 403);
        $data = $request->validate(['quantity' => ['required', 'integer', 'between:1,2147483647']]);
        $inventory->receiveCentral($request->user(), $toy, $data['quantity']);

        return response()->noContent();
    }

    public function distribute(Request $request, Toy $toy, InventoryService $inventory)
    {
        abort_unless($request->user()->hasRole(RoleNames::ADMINISTRATOR, 'web'), 403);
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'between:1,2147483647'],
            'delivery_point_id' => ['required', 'integer', 'exists:delivery_points,id'],
        ]);
        $inventory->distribute($request->user(), $toy, $data['delivery_point_id'], $data['quantity']);

        return response()->noContent();
    }

    public function operationalStock(Request $request)
    {
        $filters = $request->validate(['per_page' => ['sometimes', 'integer', 'between:1,100']]);

        return Toy::query()->select(['id', 'name', 'sku'])
            ->withSum('inventoryBalances as physical', 'on_hand_quantity')
            ->withSum('inventoryBalances as reserved', 'reserved_quantity')
            ->withSum(['inventoryBalances as central' => fn ($query) => $query->whereNull('delivery_point_id')], 'on_hand_quantity')
            ->orderBy('name')->orderBy('id')->paginate($filters['per_page'] ?? self::STOCK_PAGE_SIZE)
            ->through(function (Toy $toy): array {
                $available = (int) $toy->physical - (int) $toy->reserved;

                return [
                    'id' => $toy->id, 'name' => $toy->name, 'sku' => $toy->sku,
                    'central' => (int) $toy->central, 'available' => $available, 'status' => $available > 0 ? 'Disponible' : 'Sin stock',
                ];
            });
    }

    public function toys(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:180'], 'toy_category_id' => ['sometimes', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'], 'recommended_sex' => ['sometimes', Rule::in(['unisex', 'F', 'M'])],
            'age' => ['sometimes', 'integer', 'between:1,10'], 'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $query = Toy::query()->with('category:id,name,is_active');
        foreach (['toy_category_id', 'is_active', 'recommended_sex'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['age'])) {
            $query->where(fn ($query) => $query->whereNull('recommended_age_min')->orWhere('recommended_age_min', '<=', $filters['age']))
                ->where(fn ($query) => $query->whereNull('recommended_age_max')->orWhere('recommended_age_max', '>=', $filters['age']));
        }
        if ($search = $filters['search'] ?? null) {
            $query->where(fn ($query) => $query->whereLike('name', '%'.$search.'%')->orWhereLike('sku', '%'.$search.'%'));
        }

        return $query->orderBy('name')->orderBy('id')->paginate($filters['per_page'] ?? 20)->through($this->toyData(...));
    }

    public function toy(Toy $toy)
    {
        return response()->json(['data' => $this->toyData($toy->load('category:id,name,is_active'))]);
    }

    public function storeToy(Request $request)
    {
        return $this->saveToy($request, new Toy);
    }

    public function updateToy(Request $request, Toy $toy)
    {
        return $this->saveToy($request, $toy);
    }

    private function saveToy(Request $request, Toy $toy)
    {
        $required = $toy->exists ? ['sometimes', 'required'] : ['required'];
        $data = $request->validate([
            'toy_category_id' => [...$required, 'integer', 'exists:toy_categories,id'],
            'sku' => [...$required, 'string', 'max:64', Rule::unique('toys')->ignore($toy->id)],
            'name' => [...$required, 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:1000'],
            'recommended_age_min' => ['nullable', 'integer', 'between:1,10'],
            'recommended_age_max' => ['nullable', 'integer', 'between:1,10'],
            'recommended_sex' => ['sometimes', Rule::in(['unisex', 'F', 'M'])],
            'unit_cost' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,9999999999.99'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $status = $toy->exists ? 200 : 201;
        try {
            $toy = DB::transaction(function () use ($toy, $data): Toy {
                $record = $toy->exists ? Toy::query()->lockForUpdate()->findOrFail($toy->id) : $toy;
                $record->fill($data);
                if ($record->recommended_age_min !== null && $record->recommended_age_max !== null
                    && $record->recommended_age_min > $record->recommended_age_max) {
                    throw ValidationException::withMessages(['recommended_age_max' => 'La edad máxima debe ser mayor o igual que la mínima.']);
                }
                $record->save();

                return $record->refresh()->load('category:id,name,is_active');
            }, attempts: 3);
        } catch (QueryException $exception) {
            $field = match ($exception->getCode()) {
                '23505' => 'sku',
                '23503' => 'toy_category_id',
                default => throw $exception,
            };
            throw ValidationException::withMessages([$field => 'El código ya existe o la categoría dejó de estar disponible.']);
        }

        return response()->json(['data' => $this->toyData($toy)], $status);
    }

    public function deleteToy(Toy $toy)
    {
        return $this->deleteUnused($toy);
    }

    private function deleteUnused(Toy|ToyCategory $record)
    {
        try {
            $photo = DB::transaction(function () use ($record): ?string {
                $locked = $record->newQuery()->lockForUpdate()->findOrFail($record->id);
                $locked->delete();

                return $locked instanceof Toy ? $locked->photo_path : null;
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23503') {
                throw $exception;
            }

            return response()->json(['message' => 'El registro tiene relaciones u operaciones asociadas. Puedes desactivarlo.'], 409);
        }
        if ($photo) {
            Storage::disk('local')->delete($photo);
        }

        return response()->noContent();
    }

    public function storePhoto(Request $request, Toy $toy)
    {
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:max_width=4096,max_height=4096']]);
        $path = $request->file('photo')->store('toy-photos', 'local');
        abort_unless($path, 503, 'No se pudo guardar la fotografía.');
        try {
            $old = DB::transaction(function () use ($toy, $path): ?string {
                $locked = Toy::query()->lockForUpdate()->findOrFail($toy->id);
                $old = $locked->photo_path;
                $locked->photo_path = $path;
                $locked->save();

                return $old;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
        if ($old) {
            Storage::disk('local')->delete($old);
        }

        return response()->noContent();
    }

    public function photo(Toy $toy)
    {
        $disk = Storage::disk('local');
        abort_unless($toy->photo_path && $disk->exists($toy->photo_path), 404);

        return $disk->response($toy->photo_path, headers: ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function toyData(Toy $toy): array
    {
        return $toy->toArray() + ['has_photo' => $toy->photo_path !== null];
    }
}

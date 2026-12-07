<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Sector;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SectorController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'], 'is_active' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $query = Sector::query()->withCount(['deliveryPoints', 'organizations', 'children'])->orderBy('name');
        if (! empty($filters['search'])) {
            $search = mb_strtolower(addcslashes($filters['search'], '%_\\'));
            $query->where(fn ($builder) => $builder->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"])->orWhereRaw('LOWER(code) LIKE ?', ["%{$search}%"]));
        }
        if (array_key_exists('is_active', $filters)) {
            $query->where('is_active', $filters['is_active']);
        }

        return $query->paginate($filters['per_page'] ?? 15);
    }

    public function store(Request $request, ActivityLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:sectors,code'],
            'name' => ['required', 'string', 'max:120', 'unique:sectors,name'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $sector = Sector::query()->create($data);
        $audit->record('sector.created', $request->user(), $sector);

        return response()->json(['data' => $sector->loadCount('deliveryPoints')], JsonResponse::HTTP_CREATED);
    }

    public function show(Sector $sector): JsonResponse
    {
        return response()->json(['data' => $sector->load(['deliveryPoints', 'organizations'])->loadCount(['deliveryPoints', 'organizations', 'children'])]);
    }

    public function update(Request $request, Sector $sector, ActivityLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'code' => ['sometimes', 'required', 'string', 'max:40', Rule::unique('sectors', 'code')->ignore($sector->id)],
            'name' => ['sometimes', 'required', 'string', 'max:120', Rule::unique('sectors', 'name')->ignore($sector->id)],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $sector->fill($data)->save();
        $audit->record('sector.updated', $request->user(), $sector, ['fields' => array_keys($data)]);

        return response()->json(['data' => $sector->refresh()->loadCount('deliveryPoints')]);
    }

    public function destroy(Request $request, Sector $sector, ActivityLogger $audit): JsonResponse
    {
        if ($sector->deliveryPoints()->exists() || $sector->children()->exists() || $sector->organizations()->exists()) {
            return response()->json(['message' => 'No se puede eliminar un territorio relacionado con puntos, beneficiarios u organizaciones.'], JsonResponse::HTTP_CONFLICT);
        }
        $audit->record('sector.deleted', $request->user(), $sector);
        $sector->delete();

        return response()->json([], JsonResponse::HTTP_NO_CONTENT);
    }
}

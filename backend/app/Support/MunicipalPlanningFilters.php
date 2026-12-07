<?php

namespace App\Support;

use App\Models\Campaign;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class MunicipalPlanningFilters
{
    public static function from(Request $request): array
    {
        $filters = $request->validate([
            'campaign_id' => ['required', 'integer', 'exists:campaigns,id'],
            'year' => ['nullable', 'integer', 'between:1900,9999'],
            'sector_id' => ['nullable', 'integer', 'exists:sectors,id'],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'organization_type' => ['nullable', Rule::in(['junta_vecinos', 'jardin_infantil', 'otra'])],
            'point_id' => ['nullable', 'integer', 'exists:delivery_points,id'],
            'sex' => ['nullable', Rule::in(['F', 'M', 'unknown'])],
            'age_group' => ['nullable', Rule::in(['0-3', '4-7', '8-10', 'unknown'])],
            'status' => ['nullable', Rule::in(['registrado', 'juguete_asignado', 'entregado', 'anulado'])],
            'validation_status' => ['nullable', Rule::in(['pending', 'observed', 'validated', 'duplicate', 'matches', 'legacy'])],
            'registration_from' => ['nullable', 'date_format:Y-m-d'],
            'registration_to' => ['nullable', 'date_format:Y-m-d'],
            'delivery_from' => ['nullable', 'date_format:Y-m-d'],
            'delivery_to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        foreach (['registration', 'delivery'] as $period) {
            if (isset($filters[$period.'_from'], $filters[$period.'_to']) && $filters[$period.'_to'] < $filters[$period.'_from']) {
                throw ValidationException::withMessages([$period.'_to' => 'Selecciona una fecha final igual o posterior al inicio.']);
            }
        }
        $campaign = Campaign::query()->findOrFail($filters['campaign_id']);
        if (isset($filters['year']) && (int) $filters['year'] !== (int) $campaign->year) {
            throw ValidationException::withMessages(['year' => 'El año debe coincidir con la campaña seleccionada.']);
        }

        return [$campaign, array_filter($filters, fn ($value) => $value !== null)];
    }
}

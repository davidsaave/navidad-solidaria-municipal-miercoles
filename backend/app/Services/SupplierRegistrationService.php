<?php

namespace App\Services;

use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SupplierRegistrationService
{
    public function __construct(
        private readonly RutProtectionService $rutProtection,
        private readonly SensitiveDataEncryptionService $encryption,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function create(User $actor, array $input): Supplier
    {
        return $this->save($actor, new Supplier, $input);
    }

    public function update(User $actor, Supplier $supplier, array $input): Supplier
    {
        return $this->save($actor, $supplier, $input);
    }

    private function save(User $actor, Supplier $supplier, array $input): Supplier
    {
        if (! $actor->can('purchases.manage')) {
            throw ValidationException::withMessages(['authorization' => 'No tienes autorización para gestionar proveedores.']);
        }

        $data = Validator::make($input, [
            'legal_name' => [$supplier->exists ? 'sometimes' : 'required', 'required', 'string', 'max:180', 'regex:/\S/u'],
            'rut' => ['nullable', 'string', 'max:20'],
            'contact_email' => ['nullable', 'email:rfc', 'max:254'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'is_active' => ['sometimes', 'boolean'],
        ])->validate();

        try {
            return DB::transaction(function () use ($actor, $supplier, $data): Supplier {
                $record = $supplier->exists ? Supplier::query()->lockForUpdate()->findOrFail($supplier->id) : new Supplier;
                $event = $record->exists ? 'supplier.updated' : 'supplier.created';
                if (array_key_exists('rut', $data)) {
                    $rut = filled($data['rut']) ? $this->rutProtection->protect($data['rut']) : null;
                    $record->forceFill(['rut_ciphertext' => $rut['ciphertext'] ?? null, 'rut_hmac' => $rut['hmac'] ?? null]);
                }
                foreach (['contact_email', 'contact_phone'] as $field) {
                    if (array_key_exists($field, $data)) {
                        $record->setAttribute($field.'_ciphertext', $this->encryption->encrypt($data[$field]));
                    }
                }
                $record->fill(array_intersect_key($data, array_flip(['legal_name', 'is_active'])));
                if (isset($data['legal_name'])) {
                    $record->legal_name = trim($data['legal_name']);
                }
                $record->save();
                $this->activityLogger->record($event, $actor, $record, ['rut_protected' => $record->rut_hmac !== null]);

                return $record->refresh();
            }, attempts: 3);
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }
            throw ValidationException::withMessages(['rut' => 'Ya existe un proveedor con ese RUT.']);
        }
    }

    public function findByRut(string $rut): ?Supplier
    {
        return Supplier::query()->where('rut_hmac', $this->rutProtection->lookupHash($rut))->first();
    }
}

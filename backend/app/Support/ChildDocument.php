<?php

namespace App\Support;

/** Lee el documento del niño desde la entrada (selector RUT/IPE o el campo histórico "rut"). */
final class ChildDocument
{
    public const TYPES = ['rut', 'ipe'];

    public const LABELS = ['rut' => 'RUT', 'ipe' => 'IPE'];

    /** @return array{type: string, number: string}|null */
    public static function fromInput(array $child): ?array
    {
        $number = trim((string) ($child['document_number'] ?? ''));
        if ($number !== '') {
            return ['type' => $child['document_type'] ?? 'rut', 'number' => $number];
        }

        $rut = trim((string) ($child['rut'] ?? ''));

        return $rut !== '' ? ['type' => 'rut', 'number' => $rut] : null;
    }

    public static function rules(string $prefix = ''): array
    {
        return [
            $prefix.'rut' => ['nullable', 'string', 'max:20'],
            $prefix.'document_type' => ['nullable', 'required_with:'.$prefix.'document_number', 'in:rut,ipe'],
            $prefix.'document_number' => ['nullable', 'string', 'max:20'],
        ];
    }
}

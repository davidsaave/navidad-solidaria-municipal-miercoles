<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class RutProtectionService
{
    public function protect(string $rut): array
    {
        $canonical = $this->canonicalizeAndValidate($rut);

        return [
            'ciphertext' => Crypt::encryptString($canonical),
            'hmac' => hash_hmac('sha256', 'rut:'.$canonical, $this->hmacKey()),
        ];
    }

    public function decrypt(string $ciphertext): string
    {
        return Crypt::decryptString($ciphertext);
    }

    public function lookupHash(string $rut): string
    {
        $canonical = $this->canonicalizeAndValidate($rut);

        return hash_hmac('sha256', 'rut:'.$canonical, $this->hmacKey());
    }

    public function canonicalizeAndValidate(string $rut): string
    {
        $canonical = mb_strtoupper((string) preg_replace('/[.\-\s]/u', '', trim($rut)));

        if (! preg_match('/^\d{1,8}[0-9K]$/', $canonical)) {
            throw ValidationException::withMessages(['rut' => 'El RUT no tiene un formato válido.']);
        }

        $body = substr($canonical, 0, -1);
        $providedCheckDigit = substr($canonical, -1);
        $factor = 2;
        $sum = 0;

        for ($index = strlen($body) - 1; $index >= 0; $index--) {
            $sum += ((int) $body[$index]) * $factor;
            $factor = $factor === 7 ? 2 : $factor + 1;
        }

        $remainder = 11 - ($sum % 11);
        $expectedCheckDigit = match ($remainder) {
            11 => '0',
            10 => 'K',
            default => (string) $remainder,
        };

        if (! hash_equals($expectedCheckDigit, $providedCheckDigit)) {
            throw ValidationException::withMessages(['rut' => 'El dígito verificador del RUT no es válido.']);
        }

        return $canonical;
    }

    private function hmacKey(): string
    {
        $key = config('services.personal_data_hmac_key');

        if (! is_string($key) || strlen($key) < 32) {
            throw new RuntimeException('PERSONAL_DATA_HMAC_KEY debe configurarse con al menos 32 bytes.');
        }

        return $key;
    }
}

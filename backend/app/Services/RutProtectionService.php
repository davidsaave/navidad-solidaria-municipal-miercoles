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

    /** Protege el documento de un niño: RUT (con dígito verificador) o IPE (alfanumérico). */
    public function protectDocument(string $type, string $value): array
    {
        $canonical = $this->canonicalDocument($type, $value);

        return [
            'type' => $type,
            'ciphertext' => Crypt::encryptString($canonical),
            'hmac' => hash_hmac('sha256', $type.':'.$canonical, $this->hmacKey()),
        ];
    }

    public function documentLookupHash(string $type, string $value): string
    {
        return hash_hmac('sha256', $type.':'.$this->canonicalDocument($type, $value), $this->hmacKey());
    }

    /**
     * El IPE (Identificador Provisorio Escolar) no tiene dígito verificador público:
     * se exige un código alfanumérico de 5 a 20 caracteres con al menos un número.
     */
    public function canonicalizeIpe(string $ipe): string
    {
        $canonical = mb_strtoupper((string) preg_replace('/[.\-\s]/u', '', trim($ipe)));

        if (! preg_match('/\A(?=.*\d)[A-Z0-9]{5,20}\z/', $canonical)) {
            throw ValidationException::withMessages(['ipe' => 'El IPE debe tener entre 5 y 20 letras o números, con al menos un número.']);
        }

        return $canonical;
    }

    private function canonicalDocument(string $type, string $value): string
    {
        return match ($type) {
            'rut' => $this->canonicalizeAndValidate($value),
            'ipe' => $this->canonicalizeIpe($value),
            default => throw ValidationException::withMessages(['document_type' => 'Selecciona RUT o IPE.']),
        };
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

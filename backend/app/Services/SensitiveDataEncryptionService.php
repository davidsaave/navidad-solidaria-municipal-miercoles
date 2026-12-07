<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;

class SensitiveDataEncryptionService
{
    public function encrypt(?string $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : Crypt::encryptString($value);
    }

    public function decrypt(?string $ciphertext): ?string
    {
        return $ciphertext === null ? null : Crypt::decryptString($ciphertext);
    }
}

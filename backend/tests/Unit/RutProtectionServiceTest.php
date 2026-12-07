<?php

namespace Tests\Unit;

use App\Services\RutProtectionService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RutProtectionServiceTest extends TestCase
{
    public function test_valid_chilean_rut_is_encrypted_and_searchable_only_by_hmac(): void
    {
        $service = app(RutProtectionService::class);
        $protected = $service->protect('12.345.678-5');

        $this->assertSame('123456785', $service->decrypt($protected['ciphertext']));
        $this->assertSame($protected['hmac'], $service->lookupHash('12.345.678-5'));
        $this->assertNotSame('123456785', $protected['ciphertext']);
    }

    public function test_invalid_chilean_rut_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        app(RutProtectionService::class)->protect('12.345.678-4');
    }
}

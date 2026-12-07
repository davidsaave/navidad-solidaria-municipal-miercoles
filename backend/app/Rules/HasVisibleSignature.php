<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

final class HasVisibleSignature implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! extension_loaded('gd')) {
            $fail('La validación de firmas no está disponible. Comunícate con soporte.');

            return;
        }

        $image = $value instanceof UploadedFile ? @imagecreatefromstring((string) file_get_contents($value->getRealPath())) : false;
        if ($image === false || ! imagepalettetotruecolor($image)) {
            $fail('No fue posible leer la imagen de la firma.');

            return;
        }

        $ink = 0;
        $background = false;
        $width = imagesx($image);
        $height = imagesy($image);
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $pixel = imagecolorat($image, $x, $y);
                $alpha = ($pixel >> 24) & 0x7F;
                $brightness = (($pixel >> 16) & 0xFF) + (($pixel >> 8) & 0xFF) + ($pixel & 0xFF);
                if ($alpha < 96 && $brightness < 660) {
                    $ink++;
                } else {
                    $background = true;
                }
                if ($ink >= 4 && $background) {
                    return;
                }
            }
        }

        $fail('Dibuja una firma visible antes de confirmar la entrega.');
    }
}

<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * CR-06: lectura del código de la cédula chilena.
 * La cédula vigente trae un QR con una URL del Registro Civil que incluye el parámetro RUN;
 * la cédula antigua trae un PDF417 cuyos primeros nueve caracteres son el RUN con su dígito verificador.
 */
final class IdCardScan
{
    public const FORMATS = ['qr', 'pdf417'];

    public static function run(string $format, string $payload): string
    {
        $run = match ($format) {
            'qr' => self::runFromQr($payload),
            'pdf417' => self::runFromPdf417($payload),
            default => null,
        };
        if ($run === null) {
            throw ValidationException::withMessages(['id_scan_payload' => 'El código escaneado no corresponde a una cédula de identidad chilena.']);
        }

        return $run;
    }

    private static function runFromQr(string $payload): ?string
    {
        $query = parse_url(trim($payload), PHP_URL_QUERY);
        if (is_string($query)) {
            parse_str($query, $parameters);
            $run = $parameters['RUN'] ?? $parameters['run'] ?? null;
            if (is_string($run) && preg_match('/\A[0-9.]{7,10}-?[0-9kK]\z/', $run)) {
                return $run;
            }
        }

        return null;
    }

    private static function runFromPdf417(string $payload): ?string
    {
        if (preg_match('/\A\s*0?(\d{7,8})\s*([0-9kK])/', $payload, $match)) {
            return $match[1].'-'.$match[2];
        }

        return null;
    }
}

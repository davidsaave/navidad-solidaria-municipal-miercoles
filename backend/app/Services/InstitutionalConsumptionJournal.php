<?php

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

class InstitutionalConsumptionJournal
{
    public function __construct(private readonly ?string $directory = null) {}

    public function reserve(array $decision, iterable $committed): void
    {
        $this->withJournal($decision, function ($journal, $checkpoint, string $key, string $head, array $entries) use ($decision, $committed): void {
            foreach ($committed as $row) {
                if (! $this->matchesCommit($entries[$row->id] ?? null, $row)) {
                    throw new InvalidArgumentException('El registro independiente no concuerda con PostgreSQL. Requiere conciliación.');
                }
            }

            $id = $decision['authorization_id'];
            if (isset($entries[$id])) {
                throw new InvalidArgumentException('La autorización ya fue consumida.');
            }

            $record = json_encode([
                $id, $decision['installation_id'], $decision['operation'], $decision['payload_sha256'],
                now('UTC')->toIso8601String(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            $next = hash_hmac('sha256', $head."\n".$record, $key);
            if (fseek($journal, 0, SEEK_END) !== 0) {
                throw new RuntimeException('No se pudo abrir el final del registro independiente.');
            }
            $this->writeDurably($journal, $next.' '.$record."\n");
            if (! rewind($checkpoint)) {
                throw new RuntimeException('No se pudo actualizar el punto de control independiente.');
            }
            $this->writeDurably($checkpoint, $next."\n");
        });
    }

    public function reconcile(array $scope, iterable $committed): array
    {
        return $this->withJournal($scope, function ($journal, $checkpoint, string $key, string $head, array $entries) use ($committed): array {
            $result = [];
            foreach ($committed as $row) {
                $result[$row->id] = $this->matchesCommit($entries[$row->id] ?? null, $row) ? 'confirmed' : 'inconsistent';
            }

            return $result + array_fill_keys(array_keys($entries), 'reserved_without_commit');
        });
    }

    private function withJournal(array $scope, callable $action): mixed
    {
        $directory = $this->directory ?? (PHP_OS_FAMILY === 'Windows'
            ? 'C:/ProgramData/NavidadSolidaria/authorization-journal'
            : '/var/lib/navidad-solidaria/authorization-journal');
        $journal = $this->open($directory.'/entries');
        try {
            if (! flock($journal, LOCK_EX | LOCK_NB)) {
                throw new InvalidArgumentException('Registro independiente ocupado o no disponible.');
            }

            $checkpoint = $this->open($directory.'/head');
            try {
                $keyFile = $directory.'/key';
                $encoded = is_file($keyFile) ? @file_get_contents($keyFile, length: 128) : false;
                $key = is_string($encoded) ? base64_decode(trim($encoded), true) : false;
                if ($key === false || strlen($key) !== 32) {
                    throw new InvalidArgumentException('Clave del registro independiente ausente o inválida.');
                }

                $head = hash_hmac('sha256', "navidad-institutional-journal-v1\n".$scope['ledger_id']."\n".$scope['installation_id'], $key);
                $entries = [];
                while (($line = fgets($journal, 1024)) !== false) {
                    [$mac, $body] = array_pad(explode(' ', rtrim($line, "\n"), 2), 2, '');
                    $expected = hash_hmac('sha256', $head."\n".$body, $key);
                    if (! str_ends_with($line, "\n") || ! hash_equals($expected, $mac)) {
                        throw new InvalidArgumentException('Integridad del registro independiente inválida.');
                    }
                    $entry = json_decode($body, true);
                    if (! is_array($entry) || ! array_is_list($entry) || count($entry) !== 5
                        || ! is_string($entry[0]) || $entry[1] !== $scope['installation_id'] || isset($entries[$entry[0]])) {
                        throw new InvalidArgumentException('Contenido del registro independiente inválido.');
                    }
                    $entries[$entry[0]] = $entry;
                    $head = $mac;
                }

                if (! feof($journal) || stream_get_contents($checkpoint, 66) !== $head."\n") {
                    throw new InvalidArgumentException('El registro independiente difiere de su punto de control.');
                }

                return $action($journal, $checkpoint, $key, $head, $entries);
            } finally {
                fclose($checkpoint);
            }
        } finally {
            fclose($journal);
        }
    }

    private function matchesCommit(?array $entry, object $row): bool
    {
        return $entry !== null && $entry[2] === $row->operation && $entry[3] === $row->payload_sha256;
    }

    private function open(string $path)
    {
        $file = is_file($path) ? @fopen($path, 'r+b') : false;
        if ($file === false) {
            throw new InvalidArgumentException('Registro independiente no disponible.');
        }

        return $file;
    }

    private function writeDurably($stream, string $value): void
    {
        if (@fwrite($stream, $value) !== strlen($value) || ! @fflush($stream) || ! @fsync($stream)) {
            throw new RuntimeException('Escritura incierta en el registro independiente. Requiere conciliación.');
        }
    }
}

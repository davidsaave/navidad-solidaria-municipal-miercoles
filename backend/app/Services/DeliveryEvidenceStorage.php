<?php

namespace App\Services;

use App\Models\DeliveryEvidence;
use App\Models\DeliveryReceipt;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Psr\Http\Message\StreamInterface;

class DeliveryEvidenceStorage
{
    private const REMOTE_PREFIX = 'supabase/';

    private const BUCKET = 'evidencias-entregas';

    public function put(UploadedFile $file, string $directory, string $mime): ?string
    {
        if (config('filesystems.delivery_evidence.driver') === 'local') {
            return $file->store($directory, 'local') ?: null;
        }

        $client = $this->remote();
        if (! $client) {
            return null;
        }

        $extension = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };
        $source = $file->getRealPath();
        if ($extension === null || $source === false) {
            return null;
        }

        $path = $directory.'/'.Str::random(40).'.'.$extension;
        $stream = @fopen($source, 'rb');
        if (! is_resource($stream)) {
            return null;
        }

        try {
            $response = $client->withHeader('x-upsert', 'false')->withBody($stream, $mime)
                ->post('/object/'.self::BUCKET.'/'.$this->encoded($path));

            return $response->successful() ? self::REMOTE_PREFIX.$path : null;
        } catch (ConnectionException) {
            return null;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function read(string $key): ?StreamInterface
    {
        if (! str_starts_with($key, self::REMOTE_PREFIX)) {
            $stream = Storage::disk('local')->readStream($key);

            return is_resource($stream) ? Utils::streamFor($stream) : null;
        }

        $path = $this->remotePath($key);
        $client = $this->remote();
        if ($path === null || ! $client) {
            return null;
        }

        try {
            $response = $client->withOptions(['stream' => true, 'read_timeout' => 10])
                ->get('/object/authenticated/'.self::BUCKET.'/'.$this->encoded($path));
            $body = $response->toPsrResponse()->getBody();

            if ($response->successful()) {
                return $body;
            }

            $body->close();

            return null;
        } catch (ConnectionException) {
            return null;
        }
    }

    public function discardUnreferenced(?string $key): void
    {
        if ($key === null) {
            return;
        }

        try {
            if (DeliveryReceipt::query()->where('signature_storage_key', $key)->exists()
                || DeliveryEvidence::query()->where('storage_key', $key)->exists()) {
                return;
            }

            if (! str_starts_with($key, self::REMOTE_PREFIX)) {
                $removed = Storage::disk('local')->delete($key);
            } else {
                $path = $this->remotePath($key);
                $client = $this->remote();
                $removed = $path !== null && $client
                    && $client->delete('/object/'.self::BUCKET, ['prefixes' => [$path]])->successful();
            }

            if ($removed) {
                return;
            }
        } catch (\Throwable) {
        }

        Log::warning('No fue posible compensar un archivo de evidencia sin referencia confirmada.');
    }

    private function remote(): ?PendingRequest
    {
        $url = rtrim((string) config('filesystems.delivery_evidence.url'), '/');
        $key = (string) config('filesystems.delivery_evidence.key');
        $token = (string) config('filesystems.delivery_evidence.token');

        if (config('filesystems.delivery_evidence.driver') !== 'supabase'
            || ! preg_match('~\Ahttps://[a-z0-9]+\.supabase\.co\z~', $url) || $key === '') {
            return null;
        }

        $client = Http::baseUrl($url.'/storage/v1')->withHeader('apikey', $key)
            ->withoutRedirecting()->connectTimeout(4)->timeout(12);

        if ($token !== '') {
            return $client->withToken($token);
        }

        return str_starts_with($key, 'eyJ') ? $client->withToken($key) : $client;
    }

    private function remotePath(string $key): ?string
    {
        $path = substr($key, strlen(self::REMOTE_PREFIX));

        return preg_match('~\A(?:delivery-signatures|delivery-evidence)/[a-zA-Z0-9_-]+\.[a-zA-Z0-9]+\z~', $path)
            ? $path : null;
    }

    private function encoded(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }
}

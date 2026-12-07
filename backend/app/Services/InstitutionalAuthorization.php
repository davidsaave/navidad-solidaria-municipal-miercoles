<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use JsonException;

class InstitutionalAuthorization
{
    private const FIELDS = [
        'version', 'authorization_id', 'key_id', 'installation_id', 'environment', 'operation',
        'account_id', 'identity_sha256', 'identity_reference', 'reason', 'issued_at',
        'authorization_expires_at', 'approval_expires_at',
    ];

    public function __construct(private readonly ?string $trustedPath = null) {}

    public function verify(string $document, string $operation): array
    {
        $this->require(extension_loaded('sodium'), 'PHP Sodium es obligatorio.');
        $envelope = $this->decode($document);
        $this->require(array_keys($envelope) === ['payload', 'signature'], 'Formato de expediente inválido.');
        $bytes = $this->base64($envelope['payload']);
        $signature = $this->base64($envelope['signature'], SODIUM_CRYPTO_SIGN_BYTES);
        $payload = $this->decode($bytes);
        $this->require(array_keys($payload) === self::FIELDS
            && json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) === $bytes
            && $payload['version'] === 1, 'Formato de expediente inválido.');

        foreach (['authorization_id', 'installation_id'] as $field) {
            $this->require($this->matches($payload[$field], '/\A[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\z/'), 'Identificador inválido.');
        }

        $this->require($this->matches($payload['key_id'], '/\A[A-Za-z0-9][A-Za-z0-9._-]{0,63}\z/')
            && $this->matches($payload['identity_reference'], '/\A[A-Za-z0-9][A-Za-z0-9._-]{0,99}\z/')
            && $this->matches($payload['identity_sha256'], '/\A[a-f0-9]{64}\z/'), 'Identidad o referencia inválida.');
        $this->require($payload['operation'] === $operation && match ($operation) {
            'bootstrap' => $payload['account_id'] === null && $payload['reason'] === 'initial_setup',
            'recover' => is_int($payload['account_id']) && $payload['account_id'] > 0
                && in_array($payload['reason'], ['continuity_loss', 'credential_incident'], true),
            default => false,
        }, 'Operación o motivo incompatible con el expediente.');

        $policy = $this->policy();
        $this->require(isset($policy['keys'], $policy['revoked_authorizations'])
            && is_array($policy['keys']) && is_array($policy['revoked_authorizations'])
            && array_is_list($policy['revoked_authorizations'])
            && ($policy['installation_id'] ?? null) === $payload['installation_id']
            && ($policy['environment'] ?? null) === $payload['environment']
            && $payload['environment'] === app()->environment(), 'Destino o política de confianza inválidos.');

        $now = now('UTC');
        $issued = $this->instant($payload['issued_at']);
        $expires = $this->instant($payload['authorization_expires_at']);
        $approvalExpires = $this->instant($payload['approval_expires_at']);
        $this->require($issued->lte($now) && $expires->gt($now) && $expires->lte($issued->addDay())
            && $approvalExpires->gte($expires)
            && $this->instant($policy['valid_until'] ?? null)->gt($now), 'El expediente o la política de confianza están fuera de vigencia.');
        $this->require(! in_array($payload['authorization_id'], $policy['revoked_authorizations'], true), 'El expediente está revocado.');
        $this->require(isset($policy['keys'][$payload['key_id']]), 'Clave firmante no confiable.');
        $key = $this->base64($policy['keys'][$payload['key_id']], SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES);
        $this->require(sodium_crypto_sign_verify_detached($signature, $bytes, $key), 'Firma institucional inválida.');

        return $payload + ['payload_sha256' => hash('sha256', $bytes)] + $this->scope($policy);
    }

    public function ledgerScope(): array
    {
        return $this->scope($this->policy());
    }

    private function policy(): array
    {
        $path = $this->trustedPath ?? (PHP_OS_FAMILY === 'Windows'
            ? 'C:/ProgramData/NavidadSolidaria/institutional-trust.json'
            : '/etc/navidad-solidaria/institutional-trust.json');

        return $this->decode($this->readFile($path));
    }

    private function scope(array $policy): array
    {
        $this->require(($policy['environment'] ?? null) === app()->environment()
            && $this->matches($policy['installation_id'] ?? null, '/\A[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\z/')
            && $this->matches($policy['ledger_id'] ?? null, '/\A[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\z/')
            && $this->instant($policy['valid_until'] ?? null)->gt(now('UTC')), 'Política del registro independiente inválida o vencida.');

        return ['ledger_id' => $policy['ledger_id'], 'installation_id' => $policy['installation_id']];
    }

    public function readFile(string $path): string
    {
        $file = realpath($path);
        $value = $file && is_file($file) && is_readable($file) ? @file_get_contents($file, length: 65537) : false;
        $this->require(is_string($value) && strlen($value) <= 65536, 'Archivo de autorización o confianza ausente o inválido.');

        return $value;
    }

    public static function identity(?int $id, string $name, string $email, array $roles, array $directPermissions = []): string
    {
        sort($roles, SORT_STRING);
        sort($directPermissions, SORT_STRING);

        return hash('sha256', json_encode([$id, $name, $email, $roles, $directPermissions],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    private function instant(mixed $value): CarbonImmutable
    {
        $this->require($this->matches($value, '/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z\z/'), 'Fecha UTC inválida.');
        $instant = CarbonImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, 'UTC');
        $this->require($instant && $instant->format('Y-m-d\TH:i:s\Z') === $value, 'Fecha UTC inválida.');

        return $instant;
    }

    private function decode(string $bytes): array
    {
        try {
            $decoded = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('JSON inválido.');
        }

        $this->require(is_array($decoded), 'JSON inválido.');

        return $decoded;
    }

    private function base64(mixed $value, ?int $length = null): string
    {
        $decoded = is_string($value) ? base64_decode($value, true) : false;
        $this->require($decoded !== false && base64_encode($decoded) === $value
            && ($length === null || strlen($decoded) === $length), 'Codificación inválida.');

        return $decoded;
    }

    private function matches(mixed $value, string $pattern): bool
    {
        return is_string($value) && preg_match($pattern, $value) === 1;
    }

    private function require(bool $valid, string $message): void
    {
        if (! $valid) {
            throw new InvalidArgumentException($message);
        }
    }
}

<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\InstitutionalAdministration;
use App\Services\InstitutionalAuthorization;
use App\Services\InstitutionalConsumptionJournal;
use App\Support\RoleNames;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Input\StringInput;
use Tests\TestCase;

class InstitutionalAdministrationTest extends TestCase
{
    use RefreshDatabase;

    private string $trustPath;

    private string $journalDirectory;

    private string $ledgerId;

    private string $keyPair;

    private string $installation;

    private string $password;

    private InstitutionalAuthorization $verifier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
        $this->seed(RolePermissionSeeder::class);
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->trustPath = tempnam(sys_get_temp_dir(), 'institutional-trust-');
        $this->keyPair = sodium_crypto_sign_keypair();
        $this->installation = (string) Str::uuid();
        $this->ledgerId = (string) Str::uuid();
        $this->journalDirectory = $this->trustPath.'-journal';
        mkdir($this->journalDirectory, 0700);
        $key = random_bytes(32);
        file_put_contents($this->journalDirectory.'/key', base64_encode($key));
        file_put_contents($this->journalDirectory.'/entries', '');
        file_put_contents($this->journalDirectory.'/head', hash_hmac('sha256',
            "navidad-institutional-journal-v1\n".$this->ledgerId."\n".$this->installation, $key)."\n");
        sodium_memzero($key);
        $this->app->instance(InstitutionalConsumptionJournal::class, new InstitutionalConsumptionJournal($this->journalDirectory));
        $this->password = bin2hex(random_bytes(24)).'A1';
        $this->trust();
        $this->verifier = new InstitutionalAuthorization($this->trustPath);
        $this->app->instance(InstitutionalAuthorization::class, $this->verifier);
    }

    protected function tearDown(): void
    {
        if (isset($this->journalDirectory)) {
            foreach (['entries', 'head', 'key'] as $file) {
                $path = $this->journalDirectory.'/'.$file;
                if (is_file($path)) {
                    unlink($path);
                }
            }
            rmdir($this->journalDirectory);
        }
        if (isset($this->trustPath)) {
            unlink($this->trustPath);
        }
        if (isset($this->keyPair)) {
            sodium_memzero($this->keyPair);
        }

        parent::tearDown();
    }

    public function test_signature_must_match_trusted_key_operation_installation_and_time(): void
    {
        $data = $this->payload('bootstrap');
        $this->assertSame($data['authorization_id'], $this->verifier->verify($this->sign($data), 'bootstrap')['authorization_id']);
        $otherKey = sodium_crypto_sign_keypair();
        $cases = [
            [$this->sign($data, $otherKey), 'bootstrap', 'Firma institucional inválida.'],
            [$this->sign(array_replace($data, ['key_id' => 'unknown'])), 'bootstrap', 'Clave firmante no confiable.'],
            [$this->sign(array_replace($data, ['environment' => 'production'])), 'bootstrap', 'Destino o política de confianza inválidos.'],
            [$this->sign(array_replace($data, ['installation_id' => (string) Str::uuid()])), 'bootstrap', 'Destino o política de confianza inválidos.'],
            [$this->sign($data), 'recover', 'Operación o motivo incompatible con el expediente.'],
            [$this->sign(array_replace($data, ['authorization_expires_at' => now('UTC')->format('Y-m-d\TH:i:s\Z')])), 'bootstrap', 'El expediente o la política de confianza están fuera de vigencia.'],
            [json_encode(['payload' => 'e30=', 'signature' => 'AA==', 'key' => base64_encode(sodium_crypto_sign_publickey($otherKey))]), 'bootstrap', 'Formato de expediente inválido.'],
        ];
        foreach ($cases as [$document, $operation, $message]) {
            $this->denied(fn () => $this->verifier->verify($document, $operation), $message);
        }
        $envelope = json_decode($this->sign($data), true);
        $envelope['payload'] = base64_encode($this->encode(array_replace($data, ['identity_reference' => 'ALTERED'])));
        $this->denied(fn () => $this->verifier->verify($this->encode($envelope), 'bootstrap'), 'Firma institucional inválida.');
        $this->trust([$data['authorization_id']]);
        $this->denied(fn () => $this->verifier->verify($this->sign($data), 'bootstrap'), 'El expediente está revocado.');
        sodium_memzero($otherKey);
    }

    public function test_bootstrap_command_requires_confirmation_and_leaves_persistent_state(): void
    {
        $this->provision('initial');
        $data = $this->payload('bootstrap');
        $path = tempnam(sys_get_temp_dir(), 'signed-bootstrap-');
        file_put_contents($path, $this->sign($data));
        try {
            $this->artisan('app:admin:create-first', ['authorization' => $path])
                ->expectsQuestion('Nombre del primer administrador', 'Persona sintética')
                ->expectsQuestion('Correo del primer administrador', 'boot@example.test')
                ->expectsConfirmation('¿Confirmas aplicar la autorización '.$data['authorization_id'].' al primer administrador en el destino verificado?', 'no')
                ->assertFailed()->run();
            $this->assertDatabaseCount('users', 0);
            $this->artisan('app:admin:create-first', ['authorization' => $path])
                ->expectsQuestion('Nombre del primer administrador', 'Persona sintética')
                ->expectsQuestion('Correo del primer administrador', 'boot@example.test')
                ->expectsConfirmation('¿Confirmas aplicar la autorización '.$data['authorization_id'].' al primer administrador en el destino verificado?', 'yes')
                ->expectsQuestion('Contraseña nueva (mínimo 12 caracteres)', $this->password)
                ->expectsQuestion('Confirma la contraseña', $this->password)
                ->assertSuccessful()->run();
        } finally {
            unlink($path);
        }

        $user = User::query()->sole();
        $this->assertTrue($user->canSignIn());
        $this->assertTrue($user->activation_review_required);
        $this->assertSame(1, (int) $user->session_generation);
        $this->assertSame($data['authorization_id'], $user->activationApproval->institutional_authorization_id);
        $this->assertNull($user->activationApproval->approved_by);
        $this->assertDatabaseHas('administration_installation', ['state' => 'established']);
        $this->assertDatabaseHas('activity_logs', ['event' => 'admin.bootstrap_created', 'subject_id' => $user->id]);
        $this->denied(fn () => $this->execute($data), 'La autorización ya fue consumida.');
        $this->denied(fn () => $this->execute($this->payload('bootstrap')), 'El arranque requiere una instalación nueva acreditada.');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_unclassified_and_previously_administered_installations_cannot_bootstrap(): void
    {
        $this->denied(fn () => $this->execute($this->payload('bootstrap')), 'Destino sin aprovisionamiento institucional válido.');
        $this->provision('established');
        $this->denied(fn () => $this->execute($this->payload('bootstrap')), 'El arranque requiere una instalación nueva acreditada.');
        DB::table('administration_installation')->update(['state' => 'initial']);
        $this->historical();
        $this->denied(fn () => $this->execute($this->payload('bootstrap')), 'El arranque requiere una instalación nueva acreditada.');
    }

    public function test_cli_does_not_accept_public_key_or_force_overrides(): void
    {
        $application = $this->app->make(Kernel::class);
        $command = $application->all()['app:admin:recover'];
        $this->assertFalse($command->getDefinition()->hasOption('public-key'));
        $this->assertFalse($command->getDefinition()->hasOption('force'));
        $this->expectException(RuntimeException::class);
        $input = new StringInput('missing.json --public-key=attacker.json');
        $input->bind($command->getDefinition());
    }

    public function test_recovery_denies_identity_changes_demotion_and_remaining_eligible_admins(): void
    {
        $this->provision('established');
        $target = $this->historical();
        $data = $this->payload('recover', $target);
        $this->denied(fn () => $this->execute(array_replace($data, ['identity_sha256' => str_repeat('a', 64)])), 'La identidad o sus facultades no coinciden con el expediente.');
        $target->syncRoles([RoleNames::COORDINATOR]);
        $this->denied(fn () => $this->execute($data), 'La identidad o sus facultades no coinciden con el expediente.');
        $target->syncRoles([RoleNames::ADMINISTRATOR]);
        User::factory()->create()->assignRole(RoleNames::ADMINISTRATOR);
        $this->denied(fn () => $this->execute($data), 'Todavía hay un Administrador elegible.');
        $this->assertDatabaseCount('institutional_admin_authorizations', 0);
        $this->assertFalse($target->fresh()->canSignIn());
    }

    public function test_recovery_command_requires_a_signed_file_and_consumes_it_after_confirmation(): void
    {
        $this->provision('established');
        $target = $this->historical();
        $data = $this->payload('recover', $target);
        $path = tempnam(sys_get_temp_dir(), 'signed-recovery-');
        try {
            $this->artisan('app:admin:recover', ['authorization' => $path])->assertFailed()->run();
            $this->assertDatabaseCount('institutional_admin_authorizations', 0);
            file_put_contents($path, $this->sign($data));
            $this->artisan('app:admin:recover', ['authorization' => $path])
                ->expectsConfirmation('¿Confirmas aplicar la autorización '.$data['authorization_id'].' a la cuenta #'.$target->id.' en el destino verificado?', 'yes')
                ->expectsQuestion('Contraseña nueva (mínimo 12 caracteres)', $this->password)
                ->expectsQuestion('Confirma la contraseña', $this->password)
                ->assertSuccessful()->run();
            $this->assertDatabaseHas('institutional_admin_authorizations', ['id' => $data['authorization_id'], 'key_id' => 'owner', 'operation' => 'recover']);
        } finally {
            unlink($path);
        }
    }

    public function test_recovery_rotates_credentials_and_preserves_history_audit_and_expiry_in_non_utc_session(): void
    {
        DB::statement("SET LOCAL TIME ZONE 'Asia/Kathmandu'");
        $this->provision('established');
        $target = $this->historical();
        $old = $target->activationApproval;
        $oldRemember = $target->remember_token;
        $data = $this->payload('recover', $target);
        DB::table('sessions')->insert(['id' => 'old-session', 'user_id' => $target->id, 'payload' => 'fixture', 'last_activity' => now()->timestamp]);
        DB::table('password_reset_tokens')->insert(['email' => $target->email, 'token' => hash('sha256', random_bytes(32)), 'created_at' => now()]);
        $this->execute($data);
        $fresh = $target->fresh(['activationApproval']);
        $this->assertTrue($fresh->canSignIn());
        $this->assertSame([RoleNames::ADMINISTRATOR], $fresh->roles->pluck('name')->all());
        $this->assertNotSame($oldRemember, $fresh->remember_token);
        $this->assertSame(1, (int) $fresh->session_generation);
        $this->assertDatabaseMissing('sessions', ['user_id' => $target->id]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $target->email]);
        $this->assertSame(now()->timestamp, $old->fresh()->revoked_at->timestamp);
        $this->assertSame($old->expires_at->timestamp, $old->fresh()->expires_at->timestamp);
        $this->assertSame(strtotime($data['approval_expires_at']), $fresh->activationApproval->expires_at->timestamp);
        $event = ActivityLog::query()->where('event', 'admin.recovery_completed')->sole();
        $this->assertSame($data['authorization_id'], $event->metadata['authorization_id']);
        $this->assertSame($old->id, $event->metadata['previous_approval_id']);
        $this->assertSame($fresh->activationApproval->id, $event->metadata['approval_id']);
        $this->assertNull($event->actor_user_id);
        $this->denied(fn () => $this->execute($data), 'La autorización ya fue consumida.');
        $this->travelTo($fresh->activationApproval->expires_at);
        $this->assertFalse($fresh->canSignIn());
    }

    public function test_cookies_with_an_old_generation_cannot_be_restored_after_recovery(): void
    {
        DB::statement("SET LOCAL TIME ZONE 'America/Mexico_City'");
        $this->provision('established');
        $oldPassword = bin2hex(random_bytes(20));
        $target = $this->historical($oldPassword, true);
        $cookieName = config('session.cookie');
        $old = $this->postJson('/api/login', ['email' => $target->email, 'password' => $oldPassword])
            ->assertOk()->getCookie($cookieName, false);
        $this->assertNotNull($old);
        $session = DB::table('sessions')->where('user_id', $target->id)->sole();

        $this->travel(2)->seconds();
        $this->execute($this->payload('recover', $target->fresh()));
        $oldPayload = json_decode(base64_decode($session->payload), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(0, $oldPayload['auth']['session_generation']);
        unset($oldPayload['password_hash_web']);
        $session->payload = base64_encode(json_encode($oldPayload, JSON_THROW_ON_ERROR));
        DB::table('sessions')->insert((array) $session);

        $this->resetHarness();
        $this->withUnencryptedCookie($cookieName, $old->getValue())->withCredentials()
            ->getJson('/api/me')->assertUnauthorized()->assertJsonPath('message', 'No autorizado.');
        $this->resetHarness();
        $this->postJson('/api/login', ['email' => $target->email, 'password' => $oldPassword])->assertUnprocessable();
        $this->resetHarness();
        $new = $this->postJson('/api/login', ['email' => $target->email, 'password' => $this->password])
            ->assertOk()->getCookie($cookieName, false);
        $this->assertNotNull($new);
        $this->resetHarness();
        $this->withUnencryptedCookie($cookieName, $new->getValue())->withCredentials()
            ->getJson('/api/me')->assertOk()->assertJsonPath('data.id', $target->id);
    }

    public function test_failure_to_audit_rolls_back_all_recovery_changes(): void
    {
        $this->provision('established');
        $target = $this->historical();
        $previous = $target->activationApproval;
        DB::table('sessions')->insert(['id' => 'saved-session', 'user_id' => $target->id, 'payload' => 'fixture', 'last_activity' => now()->timestamp]);
        $data = $this->payload('recover', $target);
        DB::statement("ALTER TABLE activity_logs ADD CONSTRAINT reject_recovery_test CHECK (event <> 'admin.recovery_completed')");
        try {
            $this->execute($data);
            $this->fail('Se esperaba fallo de auditoría.');
        } catch (QueryException) {
            $this->assertDatabaseCount('institutional_admin_authorizations', 0);
            $this->assertDatabaseCount('user_activation_approvals', 1);
            $this->assertDatabaseHas('sessions', ['id' => 'saved-session']);
            $this->assertNull($previous->fresh()->revoked_at);
            $this->assertFalse($target->fresh()->canSignIn());
            $this->assertSame($target->password, $target->fresh()->password);
            $this->denied(fn () => $this->execute($data), 'La autorización ya fue consumida.');
        }
    }

    public function test_registry_unavailable_or_mismatched_checkpoint_fails_closed(): void
    {
        $this->provision('established');
        $target = $this->historical();
        $data = $this->payload('recover', $target);
        $head = file_get_contents($this->journalDirectory.'/head');
        unlink($this->journalDirectory.'/head');
        $this->denied(fn () => $this->execute($data), 'Registro independiente no disponible.');
        $this->assertFileDoesNotExist($this->journalDirectory.'/head');
        $this->assertDatabaseCount('institutional_admin_authorizations', 0);

        file_put_contents($this->journalDirectory.'/head', str_repeat('0', 64)."\n");
        $this->denied(fn () => $this->execute($data), 'El registro independiente difiere de su punto de control.');
        file_put_contents($this->journalDirectory.'/head', $head);
        file_put_contents($this->journalDirectory.'/entries', "invalid\n");
        $this->denied(fn () => $this->execute($data), 'Integridad del registro independiente inválida.');
        $this->assertDatabaseCount('activity_logs', 0);
        $this->assertFalse($target->fresh()->canSignIn());
    }

    public function test_reserved_authorization_stays_burned_after_a_failure_and_is_reconcilable(): void
    {
        $this->provision('established');
        $target = $this->historical();
        $data = $this->payload('recover', $target);
        config(['session.driver' => 'array']);
        $this->denied(fn () => $this->execute($data),
            'La recuperación requiere sesiones y tokens de restablecimiento en la conexión transaccional.');
        $this->assertDatabaseCount('institutional_admin_authorizations', 0);
        $this->assertDatabaseCount('activity_logs', 0);
        $this->assertFalse($target->fresh()->canSignIn());

        $this->artisan('app:admin:reconcile-authorizations')->assertFailed()->run();
        $journal = $this->app->make(InstitutionalConsumptionJournal::class);
        $scope = $this->verifier->ledgerScope();
        $this->assertSame([$data['authorization_id'] => 'reserved_without_commit'], $journal->reconcile($scope, []));
        config(['session.driver' => 'database']);
        $this->denied(fn () => $this->execute($data), 'La autorización ya fue consumida.');

        $entries = file_get_contents($this->journalDirectory.'/entries');
        file_put_contents($this->journalDirectory.'/entries', '');
        $this->denied(fn () => $this->execute($data), 'El registro independiente difiere de su punto de control.');
        file_put_contents($this->journalDirectory.'/entries', $entries);

        $replacement = $this->payload('recover', $target);
        $this->execute($replacement);
        $rows = DB::table('institutional_admin_authorizations')->get(['id', 'operation', 'payload_sha256']);
        $this->assertSame([
            $replacement['authorization_id'] => 'confirmed',
            $data['authorization_id'] => 'reserved_without_commit',
        ], $journal->reconcile($scope, $rows));
    }

    private function historical(?string $password = null, bool $valid = false): User
    {
        $issuer = User::factory()->create(['is_active' => false]);
        $user = User::factory()->create($password === null ? [] : ['password' => $password]);
        $user->assignRole(RoleNames::ADMINISTRATOR);
        $user->forceFill(['activation_review_required' => true])->save();
        $user->activationApproval()->create([
            'approved_by' => $issuer->id,
            'identity_fingerprint' => $user->activationIdentityFingerprint(),
            'reference' => 'TEST',
            'expires_at' => $valid ? now('UTC')->addSecond() : now('UTC')->subSecond(),
        ]);

        return $user->fresh(['roles', 'activationApproval']);
    }

    private function provision(string $state): void
    {
        config(['session.driver' => 'database']);
        DB::table('administration_installation')->insert([
            'singleton' => true, 'installation_id' => $this->installation, 'environment' => 'testing', 'state' => $state,
        ]);
    }

    private function trust(array $revoked = []): void
    {
        file_put_contents($this->trustPath, $this->encode([
            'installation_id' => $this->installation, 'environment' => 'testing', 'ledger_id' => $this->ledgerId,
            'keys' => ['owner' => base64_encode(sodium_crypto_sign_publickey($this->keyPair))],
            'revoked_authorizations' => $revoked, 'valid_until' => now('UTC')->addHour()->format('Y-m-d\TH:i:s\Z'),
        ]));
    }

    private function payload(string $operation, ?User $user = null): array
    {
        return [
            'version' => 1, 'authorization_id' => (string) Str::uuid(), 'key_id' => 'owner',
            'installation_id' => $this->installation, 'environment' => 'testing', 'operation' => $operation,
            'account_id' => $user?->id,
            'identity_sha256' => InstitutionalAuthorization::identity($user?->id, $user?->name ?? 'Persona sintética', $user?->email ?? 'boot@example.test', [RoleNames::ADMINISTRATOR]),
            'identity_reference' => 'INDEPENDENT-TEST', 'reason' => $operation === 'bootstrap' ? 'initial_setup' : 'continuity_loss',
            'issued_at' => now('UTC')->subMinute()->format('Y-m-d\TH:i:s\Z'),
            'authorization_expires_at' => now('UTC')->addMinutes(5)->format('Y-m-d\TH:i:s\Z'),
            'approval_expires_at' => now('UTC')->addDay()->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    private function sign(array $data, ?string $keyPair = null): string
    {
        $bytes = $this->encode($data);

        return $this->encode(['payload' => base64_encode($bytes), 'signature' => base64_encode(sodium_crypto_sign_detached(
            $bytes, sodium_crypto_sign_secretkey($keyPair ?? $this->keyPair)
        ))]);
    }

    private function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function execute(array $data): void
    {
        $this->app->make(InstitutionalAdministration::class)->execute(
            $this->sign($data), $data['operation'], $this->password,
            $data['operation'] === 'bootstrap' ? ['name' => 'Persona sintética', 'email' => 'boot@example.test'] : null
        );
    }

    private function denied(callable $callback, string $expected): void
    {
        try {
            $callback();
            $this->fail('Se esperaba rechazar la operación.');
        } catch (InvalidArgumentException $failure) {
            $this->assertSame($expected, $failure->getMessage());
        }
    }

    private function resetHarness(): void
    {
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $this->app['session.store']->flush();
        $name = config('session.cookie');
        unset($this->defaultCookies[$name], $this->unencryptedCookies[$name]);
    }
}

<?php

namespace App\Console\Commands;

use App\Services\InstitutionalAdministration;
use App\Services\InstitutionalAuthorization;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

abstract class InstitutionalAdminCommand extends Command
{
    protected const OPERATION = '';

    public function handle(InstitutionalAuthorization $authorization, InstitutionalAdministration $administration): int
    {
        try {
            $document = $authorization->readFile((string) $this->argument('authorization'));
            $decision = $authorization->verify($document, static::OPERATION);
            $identity = null;
            if (static::OPERATION === 'bootstrap') {
                $name = trim((string) $this->ask('Nombre del primer administrador'));
                $email = mb_strtolower(trim((string) $this->ask('Correo del primer administrador')));
                if ($name === '' || mb_strlen($name) > 255 || strlen($email) > 255 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new InvalidArgumentException('La identidad del primer administrador es inválida.');
                }
                $identity = ['name' => $name, 'email' => $email];
            }

            $target = $decision['account_id'] === null ? 'al primer administrador' : 'a la cuenta #'.$decision['account_id'];
            if (! $this->confirm('¿Confirmas aplicar la autorización '.$decision['authorization_id'].' '.$target.' en el destino verificado?')) {
                return self::FAILURE;
            }

            $password = (string) $this->secret('Contraseña nueva (mínimo 12 caracteres)', false);
            $confirmation = (string) $this->secret('Confirma la contraseña', false);
            if (mb_strlen($password) < 12 || strlen($password) > 72 || ! preg_match('/\pL/u', $password)
                || ! preg_match('/[0-9]/', $password) || $password !== $confirmation) {
                throw new InvalidArgumentException('La contraseña o su confirmación no cumplen la política.');
            }

            $administration->execute($document, static::OPERATION, $password, $identity);
            $this->info('Autorización consumida. La cuenta debe iniciar sesión con su contraseña nueva.');

            return self::SUCCESS;
        } catch (InvalidArgumentException $failure) {
            $this->error($failure->getMessage());
        } catch (Throwable) {
            $this->error('La operación falló. Revisa el estado y la auditoría sin repetir la autorización automáticamente.');
        }

        return self::FAILURE;
    }
}

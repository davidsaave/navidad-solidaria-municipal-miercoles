<?php

namespace App\Console\Commands;

class RecoverAdministrator extends InstitutionalAdminCommand
{
    protected const OPERATION = 'recover';

    protected $signature = 'app:admin:recover {authorization : Ruta del expediente firmado}';

    protected $description = 'Recuperar un administrador existente con autorización institucional';
}

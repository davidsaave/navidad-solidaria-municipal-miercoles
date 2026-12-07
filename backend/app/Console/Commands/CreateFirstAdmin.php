<?php

namespace App\Console\Commands;

class CreateFirstAdmin extends InstitutionalAdminCommand
{
    protected const OPERATION = 'bootstrap';

    protected $signature = 'app:admin:create-first {authorization : Ruta del expediente firmado}';

    protected $description = 'Aprovisionar el primer administrador con autorización institucional';
}

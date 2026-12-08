<?php

namespace App\Support;

final class RoleNames
{
    public const ADMINISTRATOR = 'Administrador';

    public const COORDINATOR = 'Coordinador';

    public const MANAGER = 'Encargado';

    public const DELIVERER = 'Entregador';

    /** Rol inicial editable: crea cuentas territoriales sin administrar roles (CR-01). No es un rol base del sistema. */
    public const SUPERVISOR = 'Supervisor';

    public const OPERATIONAL = [self::ADMINISTRATOR, self::MANAGER, self::DELIVERER];

    public const ALL = [
        self::ADMINISTRATOR,
        self::COORDINATOR,
        self::MANAGER,
        self::DELIVERER,
    ];
}

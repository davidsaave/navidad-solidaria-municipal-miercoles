<?php

namespace App\Support;

final class RoleNames
{
    public const ADMINISTRATOR = 'Administrador';

    public const COORDINATOR = 'Coordinador';

    public const MANAGER = 'Encargado';

    public const DELIVERER = 'Entregador';

    public const OPERATIONAL = [self::ADMINISTRATOR, self::MANAGER, self::DELIVERER];

    public const ALL = [
        self::ADMINISTRATOR,
        self::COORDINATOR,
        self::MANAGER,
        self::DELIVERER,
    ];
}

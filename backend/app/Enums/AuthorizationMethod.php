<?php

namespace App\Enums;

enum AuthorizationMethod: string
{
    case OneTimeCode = 'codigo_unico';
    case InPerson = 'presencial';
}

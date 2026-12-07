<?php

namespace App\Enums;

enum RegistrationStatus: string
{
    case Registered = 'registrado';
    case ToyAssigned = 'juguete_asignado';
    case Delivered = 'entregado';
    case Cancelled = 'anulado';
}

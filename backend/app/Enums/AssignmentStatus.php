<?php

namespace App\Enums;

enum AssignmentStatus: string
{
    case Reserved = 'reservado';
    case Delivered = 'entregado';
    case Cancelled = 'cancelado';
}

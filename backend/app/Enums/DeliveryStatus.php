<?php

namespace App\Enums;

enum DeliveryStatus: string
{
    case Delivered = 'entregada';
    case Voided = 'anulada';
}

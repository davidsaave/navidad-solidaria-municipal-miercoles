<?php

namespace App\Enums;

enum PurchaseStatus: string
{
    case Draft = 'borrador';
    case Ordered = 'ordenada';
    case PartialReceipt = 'recepcion_parcial';
    case Received = 'recibida';
    case Cancelled = 'anulada';
}

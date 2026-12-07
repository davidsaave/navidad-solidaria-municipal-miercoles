<?php

namespace App\Enums;

enum InventoryMovementType: string
{
    case Receipt = 'recepcion';
    case Reservation = 'reserva';
    case ReservationRelease = 'liberacion_reserva';
    case Delivery = 'entrega';
    case DeliveryReversal = 'reversion_entrega';
    case Adjustment = 'ajuste';
}

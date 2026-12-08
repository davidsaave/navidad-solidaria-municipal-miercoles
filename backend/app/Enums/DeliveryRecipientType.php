<?php

namespace App\Enums;

enum DeliveryRecipientType: string
{
    case Guardian = 'apoderado';
    case AuthorizedThirdParty = 'tercero_autorizado';
    case Subsidiary = 'retiro_subsidiario';
}

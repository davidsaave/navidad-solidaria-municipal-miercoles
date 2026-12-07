<?php

namespace App\Enums;

enum EvidenceAccessType: string
{
    case ReceiptViewed = 'delivery.receipt_viewed';
    case SignatureDownloaded = 'delivery.signature_downloaded';
    case PhotoDownloaded = 'delivery.photo_downloaded';
}

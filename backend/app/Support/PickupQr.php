<?php

namespace App\Support;

use App\Enums\CampaignStatus;
use App\Enums\RegistrationStatus;
use App\Models\CampaignRegistration;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

final class PickupQr
{
    public static function issue(CampaignRegistration $registration): ?string
    {
        if ($registration->validation_status !== 'validated' || $registration->status === RegistrationStatus::Cancelled
            || ! in_array($registration->campaign->status, [CampaignStatus::Open, CampaignStatus::Closed], true)) {
            return null;
        }

        $reference = implode(':', ['pickup-v1', $registration->id, $registration->campaign_id]);

        return 'NSM1.'.rtrim(strtr(Crypt::encryptString($reference), '+/', '-_'), '=');
    }

    public static function resolve(string $payload): ?array
    {
        if (! preg_match('/\ANSM1\.([A-Za-z0-9_-]{100,480})\z/', $payload, $parts)) {
            return null;
        }
        $encoded = strtr($parts[1], '-_', '+/');
        if (($remainder = strlen($encoded) % 4) !== 0) {
            $encoded .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode($encoded, true);
        if ($decoded === false || base64_encode($decoded) !== $encoded) {
            return null;
        }

        try {
            $reference = Crypt::decryptString($encoded);
        } catch (DecryptException) {
            return null;
        }

        return preg_match('/\Apickup-v1:([1-9][0-9]{0,18}):([1-9][0-9]{0,18})\z/', $reference, $ids)
            ? ['registration' => $ids[1], 'campaign' => $ids[2]]
            : null;
    }
}

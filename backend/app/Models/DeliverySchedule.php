<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliverySchedule extends Model
{
    protected $fillable = ['campaign_id', 'delivery_date', 'starts_at', 'ends_at'];

    public static function dateAllowed(Campaign $campaign, string $date): bool
    {
        return ($campaign->starts_on === null || $date >= $campaign->starts_on->toDateString())
            && ($campaign->ends_on === null || $date <= $campaign->ends_on->toDateString());
    }

    public function publicDetails(): array
    {
        return [
            'delivery_date' => $this->delivery_date,
            'starts_at' => substr($this->starts_at, 0, 5),
            'ends_at' => substr($this->ends_at, 0, 5),
            'timezone' => 'America/Santiago',
        ];
    }
}

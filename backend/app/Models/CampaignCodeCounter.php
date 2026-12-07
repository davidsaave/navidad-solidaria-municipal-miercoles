<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignCodeCounter extends Model
{
    protected $primaryKey = 'campaign_id';

    public $incrementing = false;

    protected $fillable = ['campaign_id', 'last_number'];

    protected function casts(): array
    {
        return ['campaign_id' => 'integer', 'last_number' => 'integer'];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}

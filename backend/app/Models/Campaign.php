<?php

namespace App\Models;

use App\Enums\CampaignStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Campaign extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'description', 'year', 'starts_on', 'ends_on', 'status', 'created_by'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date', 'status' => CampaignStatus::class];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(CampaignRegistration::class);
    }

    public function codeCounter(): HasOne
    {
        return $this->hasOne(CampaignCodeCounter::class);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }
}

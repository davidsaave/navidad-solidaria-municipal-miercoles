<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Child extends Model
{
    protected $fillable = [
        'first_name', 'last_name', 'second_last_name', 'birth_date', 'sex', 'address', 'sector_id', 'observations', 'rut_ciphertext', 'rut_hmac', 'document_type', 'status',
        'duplicate_review_status', 'duplicate_reviewed_by', 'possible_duplicate_of', 'duplicate_reviewed_at', 'created_by',
    ];

    protected $hidden = ['rut_ciphertext', 'rut_hmac'];

    protected function casts(): array
    {
        return ['birth_date' => 'date', 'status' => 'string', 'duplicate_reviewed_at' => 'immutable_datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    public function possibleDuplicateOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'possible_duplicate_of');
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'child_guardians')
            ->withPivot(['id', 'relationship', 'is_primary', 'authorized_to_collect', 'ended_at', 'created_by'])
            ->withTimestamps();
    }

    public function campaignRegistrations(): HasMany
    {
        return $this->hasMany(CampaignRegistration::class);
    }

    public function currentGuardians(): BelongsToMany
    {
        return $this->guardians()->wherePivotNull('ended_at');
    }

    public function scopePotentialDuplicates($query, string $birthDate)
    {
        return $query->where('birth_date', $birthDate);
    }

    public function mayMatchName(string $firstName, string $lastName, ?string $secondLastName): bool
    {
        $normalize = static fn (?string $name): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', Str::ascii((string) $name))));

        if ($normalize($this->first_name) !== $normalize($firstName) || $normalize($this->last_name) !== $normalize($lastName)) {
            return false;
        }

        $storedSecond = $normalize($this->second_last_name);
        $inputSecond = $normalize($secondLastName);

        return $storedSecond === '' || $inputSecond === '' || $storedSecond === $inputSecond;
    }
}

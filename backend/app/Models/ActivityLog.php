<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class ActivityLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'actor_user_id',
        'event',
        'subject_type',
        'subject_id',
        'metadata',
    ];

    protected static function booted(): void
    {
        // CR-08: la auditoría no se edita ni se borra desde la aplicación; la base de datos también lo impide.
        $deny = static fn () => throw new LogicException('El registro de auditoría es inmutable.');
        static::updating($deny);
        static::deleting($deny);
    }

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}

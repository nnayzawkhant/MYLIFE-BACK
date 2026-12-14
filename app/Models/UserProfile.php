<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class UserProfile extends Model
{
    protected $fillable = [
        'uuid',
        'first_name',
        'last_name',
        'display_name',
        'date_of_birth',
        'gender',
        'address',
        'city',
        'country',
        'bio',
        'avatar_path',
        'timezone',
    ];

    protected static function booted(): void
    {
        static::creating(function (UserProfile $profile): void {
            $profile->uuid ??= (string) Str::uuid();
        });
    }

    protected function casts(): array
    {
        return ['date_of_birth' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

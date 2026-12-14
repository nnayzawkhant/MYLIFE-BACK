<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Tag extends Model
{
    protected $fillable = [
        'uuid',
        'user_id',
        'name',
        'normalized_name',
        'color',
    ];

    protected static function booted(): void
    {
        static::creating(function (Tag $tag): void {
            $tag->uuid ??= (string) Str::uuid();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

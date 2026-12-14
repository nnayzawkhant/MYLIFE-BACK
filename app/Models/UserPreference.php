<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserPreference extends Model
{
    protected $fillable = [
        'user_id',
        'language',
        'theme',
        'currency',
        'timezone',
        'date_format',
        'notification_enabled',
        'notification_preferences',
    ];

    protected function casts(): array
    {
        return [
            'notification_preferences' => 'array',
            'notification_enabled' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

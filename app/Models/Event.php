<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Event extends Model
{
    use SoftDeletes;

    public const STATUSES = ['scheduled', 'cancelled'];

    public const RECURRENCES = ['daily', 'weekly', 'monthly', 'yearly'];

    protected $fillable = [
        'uuid',
        'user_id',
        'title',
        'description',
        'category',
        'category_id',
        'location',
        'starts_at',
        'ends_at',
        'is_all_day',
        'timezone',
        'recurrence_rule',
        'recurrence_end_at',
        'color',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'recurrence_end_at' => 'immutable_datetime',
            'recurrence_rule' => 'array',
            'is_all_day' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Event $event): void {
            $event->uuid ??= (string) Str::uuid();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function eventCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable', 'taggables', 'taggable_id', 'tag_id')
            ->withPivot('user_id');
    }
}

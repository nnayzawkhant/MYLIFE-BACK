<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Memory extends Model
{
    use SoftDeletes;

    public const TYPES = ['text', 'photo', 'document', 'voice', 'mixed'];

    protected $fillable = [
        'uuid',
        'client_uuid',
        'user_id',
        'category_id',
        'title',
        'description',
        'memory_type',
        'memory_date',
        'is_favorite',
        'is_archived',
    ];

    protected function casts(): array
    {
        return [
            'memory_date' => 'immutable_datetime',
            'is_favorite' => 'boolean',
            'is_archived' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Memory $memory): void {
            $memory->uuid ??= (string) Str::uuid();
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(MemoryAttachment::class);
    }

    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable', 'taggables', 'taggable_id', 'tag_id')
            ->withPivot('user_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Task extends Model
{
    use SoftDeletes;

    public const STATUSES = ['pending', 'in_progress', 'completed', 'cancelled'];

    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];

    protected $fillable = [
        'uuid',
        'user_id',
        'title',
        'description',
        'category_id',
        'parent_task_id',
        'priority',
        'status',
        'start_at',
        'due_at',
        'estimated_minutes',
        'actual_minutes',
        'completed_at',
        'sort_order',
        'is_pinned',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'immutable_datetime',
            'due_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'estimated_minutes' => 'integer',
            'actual_minutes' => 'integer',
            'sort_order' => 'integer',
            'is_pinned' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Task $task): void {
            $task->uuid ??= (string) Str::uuid();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function taskCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function parentTask(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_task_id');
    }

    public function subtasks(): HasMany
    {
        return $this->hasMany(self::class, 'parent_task_id')
            ->orderBy('sort_order')
            ->orderBy('created_at');
    }

    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable', 'taggables', 'taggable_id', 'tag_id')
            ->withPivot('user_id');
    }
}

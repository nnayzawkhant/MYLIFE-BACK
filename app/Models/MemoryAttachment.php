<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class MemoryAttachment extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'client_uuid',
        'user_id',
        'memory_id',
        'transaction_id',
        'attachment_type',
        'original_name',
        'storage_path',
        'mime_type',
        'file_size',
        'duration_seconds',
        'checksum',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'duration_seconds' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (MemoryAttachment $attachment): void {
            $attachment->uuid ??= (string) Str::uuid();
        });
    }

    public function memory(): BelongsTo
    {
        return $this->belongsTo(Memory::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(FinanceTransaction::class);
    }
}

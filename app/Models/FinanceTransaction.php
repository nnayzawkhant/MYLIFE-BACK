<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class FinanceTransaction extends Model
{
    use SoftDeletes;

    public const TYPES = ['income', 'expense'];

    protected $table = 'transactions';

    protected $fillable = [
        'uuid',
        'client_uuid',
        'user_id',
        'wallet_id',
        'category_id',
        'type',
        'category',
        'description',
        'currency',
        'amount',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (FinanceTransaction $transaction): void {
            $transaction->uuid ??= (string) Str::uuid();
        });
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function categoryModel(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(MemoryAttachment::class, 'transaction_id');
    }
}

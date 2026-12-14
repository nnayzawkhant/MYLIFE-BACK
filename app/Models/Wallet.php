<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Wallet extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'client_uuid',
        'user_id',
        'name',
        'currency',
        'opening_balance',
    ];

    protected static function booted(): void
    {
        static::creating(function (Wallet $wallet): void {
            $wallet->uuid ??= (string) Str::uuid();
        });
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(FinanceTransaction::class);
    }
}

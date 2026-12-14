<?php

namespace App\Services\Finance;

use App\Models\Category;
use App\Models\FinanceTransaction;
use App\Models\MemoryAttachment;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Memories\MemoryAttachmentService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PersonalFinanceService
{
    public function __construct(private readonly MemoryAttachmentService $attachments) {}

    public function wallets(User $user): array
    {
        $transactionTotals = DB::table('transactions')
            ->whereNull('deleted_at')
            ->select('wallet_id')
            ->selectRaw("SUM(CASE WHEN type = 'income' THEN amount WHEN type = 'expense' THEN -amount ELSE 0 END) AS net")
            ->groupBy('wallet_id');

        return Wallet::query()
            ->where('user_id', $user->id)
            ->leftJoinSub($transactionTotals, 'tx_totals', 'tx_totals.wallet_id', '=', 'wallets.id')
            ->select('wallets.*')
            ->selectRaw('wallets.opening_balance + COALESCE(tx_totals.net, 0) AS balance')
            ->orderBy('name')
            ->get()
            ->map(fn (Wallet $wallet): array => [
                ...$wallet->toArray(),
                'balance' => $this->decimalString($wallet->getAttribute('balance')),
            ])
            ->all();
    }

    public function createWallet(User $user, array $attributes): Wallet
    {
        if (isset($attributes['client_uuid'])) {
            $existing = Wallet::query()
                ->where('user_id', $user->id)
                ->where('client_uuid', $attributes['client_uuid'])
                ->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        return Wallet::query()->create([
            'client_uuid' => $attributes['client_uuid'] ?? null,
            'user_id' => $user->id,
            'name' => trim($attributes['name']),
            'currency' => $attributes['currency'],
            'opening_balance' => $attributes['opening_balance'] ?? '0',
        ]);
    }

    public function updateWallet(User $user, string $uuid, array $attributes): Wallet
    {
        $wallet = $this->walletFor($user, $uuid);
        $hasTransactions = FinanceTransaction::withTrashed()
            ->where('user_id', $user->id)
            ->where('wallet_id', $wallet->id)
            ->exists();
        if ($hasTransactions && isset($attributes['currency']) &&
            $attributes['currency'] !== $wallet->currency) {
            throw ValidationException::withMessages([
                'currency' => ['A wallet currency cannot change after transactions have been recorded.'],
            ]);
        }
        $wallet->fill([
            'name' => trim($attributes['name']),
            'currency' => $attributes['currency'],
            'opening_balance' => $attributes['opening_balance'] ?? $wallet->opening_balance,
        ])->save();

        return $wallet->fresh();
    }

    public function deleteWallet(User $user, string $uuid): void
    {
        $wallet = $this->walletFor($user, $uuid);
        if (FinanceTransaction::withTrashed()
            ->where('user_id', $user->id)
            ->where('wallet_id', $wallet->id)
            ->exists()) {
            throw ValidationException::withMessages([
                'wallet' => ['Wallets with transaction history cannot be deleted.'],
            ]);
        }
        $wallet->delete();
    }

    public function listTransactions(User $user, array $filters): LengthAwarePaginator
    {
        $query = $this->transactionQuery($user);
        if (isset($filters['type'])) {
            $query->where('type', $filters['type']);
        }
        if (isset($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(fn (Builder $builder): Builder => $builder
                ->where('description', 'like', '%'.$search.'%')
                ->orWhere('category', 'like', '%'.$search.'%'));
        }
        if (isset($filters['category_uuid'])) {
            $query->whereHas('categoryModel', fn (Builder $category): Builder => $category
                ->where('uuid', $filters['category_uuid'])
                ->where('user_id', $user->id));
        }
        if (isset($filters['wallet_uuid'])) {
            $query->whereHas('wallet', fn (Builder $wallet): Builder => $wallet
                ->where('uuid', $filters['wallet_uuid'])
                ->where('user_id', $user->id));
        }
        $timezone = $this->timezone($user);
        if (isset($filters['from_date'])) {
            $query->where('occurred_at', '>=', $this->localDate($filters['from_date'], $timezone)->utc());
        }
        if (isset($filters['to_date'])) {
            $query->where('occurred_at', '<', $this->localDate($filters['to_date'], $timezone)->addDay()->utc());
        }

        return $query
            ->orderBy('occurred_at', $filters['sort_direction'] ?? 'desc')
            ->paginate($filters['per_page'] ?? 20);
    }

    public function findTransaction(User $user, string $uuid): FinanceTransaction
    {
        return $this->transactionQuery($user)->where('uuid', $uuid)->firstOrFail();
    }

    public function createTransaction(User $user, array $attributes): FinanceTransaction
    {
        $existing = FinanceTransaction::query()
            ->where('user_id', $user->id)
            ->where('client_uuid', $attributes['client_uuid'])
            ->first();
        if ($existing !== null) {
            return $this->findTransaction($user, $existing->uuid);
        }
        $wallet = $this->walletFor($user, $attributes['wallet_uuid']);
        $currency = $attributes['currency'] ?? $wallet->currency;
        if ($currency !== $wallet->currency) {
            throw ValidationException::withMessages([
                'currency' => ['The transaction currency must match the selected wallet.'],
            ]);
        }
        $category = $this->resolveCategory($user, $attributes['category_uuid'] ?? null, $attributes['type']);
        $transaction = FinanceTransaction::query()->create([
            'client_uuid' => $attributes['client_uuid'],
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'category_id' => $category?->id,
            'type' => $attributes['type'],
            'category' => $category?->name ?? trim($attributes['category']),
            'description' => trim((string) ($attributes['description'] ?? '')),
            'currency' => $currency,
            'amount' => number_format((float) $attributes['amount'], 4, '.', ''),
            'occurred_at' => $this->toUtc($attributes['occurred_at'], $user),
        ]);

        return $this->findTransaction($user, $transaction->uuid);
    }

    public function updateTransaction(User $user, string $uuid, array $attributes): FinanceTransaction
    {
        return DB::transaction(function () use ($user, $uuid, $attributes): FinanceTransaction {
            $transaction = FinanceTransaction::query()
                ->where('user_id', $user->id)
                ->where('uuid', $uuid)
                ->lockForUpdate()
                ->firstOrFail();
            if (isset($attributes['expected_updated_at']) &&
                ! $transaction->updated_at?->utc()->equalTo(CarbonImmutable::parse($attributes['expected_updated_at'])->utc())) {
                abort(409, 'This transaction changed on the server. Refresh it before applying this update.');
            }
            unset($attributes['expected_updated_at']);
            $wallet = isset($attributes['wallet_uuid'])
                ? $this->walletFor($user, $attributes['wallet_uuid'])
                : $transaction->wallet;
            $currency = $attributes['currency'] ?? $transaction->currency;
            if ($currency !== $wallet->currency) {
                throw ValidationException::withMessages([
                    'currency' => ['The transaction currency must match the selected wallet.'],
                ]);
            }
            $type = $attributes['type'] ?? $transaction->type;
            $category = array_key_exists('category_uuid', $attributes)
                ? $this->resolveCategory($user, $attributes['category_uuid'], $type)
                : ($type === $transaction->type ? $transaction->categoryModel : null);
            if (isset($attributes['occurred_at'])) {
                $attributes['occurred_at'] = $this->toUtc($attributes['occurred_at'], $user);
            }
            if (array_key_exists('description', $attributes)) {
                $attributes['description'] = trim((string) $attributes['description']);
            }
            $transaction->fill([
                ...array_intersect_key($attributes, array_flip(['type', 'amount', 'description', 'occurred_at'])),
                'wallet_id' => $wallet->id,
                'currency' => $currency,
                'category_id' => $category?->id,
                'category' => $category?->name ?? ($attributes['category'] ?? $transaction->category),
                'amount' => isset($attributes['amount'])
                    ? number_format((float) $attributes['amount'], 4, '.', '')
                    : $transaction->amount,
            ])->save();

            return $this->findTransaction($user, $uuid);
        });
    }

    public function deleteTransaction(User $user, string $uuid): void
    {
        $transaction = $this->findTransaction($user, $uuid);
        $transaction->attachments->each(function (MemoryAttachment $attachment): void {
            $this->attachments->deleteFile($attachment);
            $attachment->delete();
        });
        $transaction->delete();
    }

    public function storeReceipt(
        User $user,
        string $uuid,
        string $clientUuid,
        UploadedFile $file,
    ): MemoryAttachment {
        $transaction = FinanceTransaction::query()
            ->where('user_id', $user->id)
            ->where('uuid', $uuid)
            ->firstOrFail();

        return $this->attachments->storeForTransaction($user, $transaction, $clientUuid, $file);
    }

    public function deleteReceipt(User $user, string $transactionUuid, string $attachmentUuid): void
    {
        $transaction = $this->findTransaction($user, $transactionUuid);
        $attachment = $transaction->attachments()
            ->where('uuid', $attachmentUuid)
            ->firstOrFail();
        $this->attachments->deleteFile($attachment);
        $attachment->delete();
    }

    public function summary(User $user): array
    {
        $timezone = $this->timezone($user);
        $now = CarbonImmutable::now($timezone);
        $todayStart = $now->startOfDay()->utc();
        $tomorrowStart = $now->addDay()->startOfDay()->utc();
        $monthStart = $now->startOfMonth()->utc();
        $nextMonthStart = $now->startOfMonth()->addMonth()->utc();
        $base = FinanceTransaction::query()
            ->where('user_id', $user->id)
            ->where('currency', $this->currency($user));

        $today = $this->totals((clone $base)
            ->where('occurred_at', '>=', $todayStart)
            ->where('occurred_at', '<', $tomorrowStart));
        $month = $this->totals((clone $base)
            ->where('occurred_at', '>=', $monthStart)
            ->where('occurred_at', '<', $nextMonthStart));

        return [
            'currency' => $this->currency($user),
            'timezone' => $timezone,
            'today' => $today,
            'month' => $month,
            'wallets' => $this->wallets($user),
        ];
    }

    private function transactionQuery(User $user): Builder
    {
        return FinanceTransaction::query()
            ->where('user_id', $user->id)
            ->with(['wallet', 'categoryModel', 'attachments']);
    }

    private function walletFor(User $user, string $uuid): Wallet
    {
        return Wallet::query()
            ->where('user_id', $user->id)
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    private function resolveCategory(User $user, ?string $uuid, string $type): ?Category
    {
        if ($uuid === null || $uuid === '') {
            return null;
        }
        $categoryType = $type === 'income' ? 'income' : 'expenses';
        $category = Category::query()
            ->where('user_id', $user->id)
            ->where('uuid', $uuid)
            ->where('type', $categoryType)
            ->where('is_active', true)
            ->first();
        if ($category === null) {
            throw ValidationException::withMessages([
                'category_uuid' => ["Select an active {$categoryType} category owned by this account."],
            ]);
        }

        return $category;
    }

    private function totals(Builder $query): array
    {
        $totals = $query
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS income")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS expenses")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'income' THEN amount WHEN type = 'expense' THEN -amount ELSE 0 END), 0) AS net")
            ->first();

        return [
            'income' => $this->decimalString($totals->income),
            'expenses' => $this->decimalString($totals->expenses),
            'balance' => $this->decimalString($totals->net),
        ];
    }

    private function decimalString(mixed $value): string
    {
        $amount = (string) $value;
        $negative = str_starts_with($amount, '-');
        $absolute = $negative ? substr($amount, 1) : $amount;
        [$whole, $fraction] = array_pad(explode('.', $absolute, 2), 2, '');
        $whole = ltrim($whole, '0') ?: '0';
        $fraction = substr(str_pad($fraction, 4, '0'), 0, 4);
        $sign = $negative && ($whole !== '0' || trim($fraction, '0') !== '') ? '-' : '';

        return $sign.$whole.'.'.$fraction;
    }

    private function currency(User $user): string
    {
        $user->loadMissing('preferences');

        return $user->preferences?->currency ?? 'MMK';
    }

    private function timezone(User $user): string
    {
        $user->loadMissing(['preferences', 'profile']);

        return $user->preferences?->timezone ?? $user->profile?->timezone ?? 'Asia/Yangon';
    }

    private function toUtc(string $value, User $user): CarbonImmutable
    {
        return CarbonImmutable::parse($value, $this->timezone($user))->utc();
    }

    private function localDate(string $date, string $timezone): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone);
    }
}

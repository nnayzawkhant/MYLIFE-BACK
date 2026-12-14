<?php

namespace App\Services\Dashboard;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class DashboardAnalyticsService
{
    public function build(
        User $user,
        string $period,
        string $timezone,
        string $currency,
        ?string $startDate = null,
        ?string $endDate = null,
    ): array {
        $now = CarbonImmutable::now($timezone);

        [$start, $end] = match ($period) {
            'month' => [$now->startOfMonth(), $now->endOfMonth()],
            'year' => [$now->startOfYear(), $now->endOfYear()],
            'custom' => [
                CarbonImmutable::createFromFormat('!Y-m-d', $startDate, $timezone),
                CarbonImmutable::createFromFormat('!Y-m-d', $endDate, $timezone)->endOfDay(),
            ],
            default => [
                $now->startOfWeek(CarbonImmutable::MONDAY),
                $now->endOfWeek(CarbonImmutable::SUNDAY),
            ],
        };
        $start = $start->startOfDay();
        $endExclusive = $end->startOfDay()->addDay();
        $isYear = $period === 'year';
        $labels = [];
        $bucketDates = [];
        for ($date = $start; $date < $endExclusive; $date = $isYear ? $date->addMonth() : $date->addDay()) {
            $key = $isYear ? $date->format('Y-m') : $date->toDateString();
            $labels[] = $isYear ? $date->format('M') : $date->format('m/d');
            $bucketDates[$key] = $date->toDateString();
        }

        $incomeByBucket = array_fill_keys(array_keys($bucketDates), 0.0);
        $expenseByBucket = array_fill_keys(array_keys($bucketDates), 0.0);
        $expenseCategories = [];
        $incomeTotal = 0.0;
        $expenseTotal = 0.0;
        $transactions = DB::table('transactions')
            ->where('user_id', $user->id)
            ->where('currency', $currency)
            ->where('occurred_at', '>=', $this->utc($start))
            ->where('occurred_at', '<', $this->utc($endExclusive))
            ->get(['type', 'category', 'amount', 'occurred_at']);

        foreach ($transactions as $transaction) {
            $date = CarbonImmutable::parse($transaction->occurred_at, 'UTC')->setTimezone($timezone);
            $key = $isYear ? $date->format('Y-m') : $date->toDateString();
            $amount = (float) $transaction->amount;
            if ($transaction->type === 'income') {
                $incomeByBucket[$key] += $amount;
                $incomeTotal += $amount;
            } elseif ($transaction->type === 'expense') {
                $expenseByBucket[$key] += $amount;
                $expenseTotal += $amount;
                $category = $transaction->category ?: 'Other';
                $expenseCategories[$category] = ($expenseCategories[$category] ?? 0) + $amount;
            }
        }

        $taskRows = DB::table('tasks')
            ->where('user_id', $user->id)
            ->whereNull('deleted_at')
            ->whereNull('parent_task_id')
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('due_at')
            ->where('due_at', '>=', $this->utc($start))
            ->where('due_at', '<', $this->utc($endExclusive))
            ->get(['due_at', 'status', 'completed_at']);
        $completedByBucket = array_fill_keys(array_keys($bucketDates), 0);
        foreach ($taskRows as $task) {
            if ($task->status !== 'completed' || $task->completed_at === null) {
                continue;
            }
            $date = CarbonImmutable::parse($task->completed_at, 'UTC')->setTimezone($timezone);
            $key = $isYear ? $date->format('Y-m') : $date->toDateString();
            if (array_key_exists($key, $completedByBucket)) {
                $completedByBucket[$key]++;
            }
        }
        $taskCompleted = $taskRows->where('status', 'completed')->count();
        $taskPending = $taskRows->count() - $taskCompleted;
        $taskOverdue = $taskRows->filter(
            fn (object $task): bool => in_array($task->status, ['pending', 'in_progress'], true)
                && $task->due_at < $this->utc($now),
        )->count();

        $goalProgress = DB::table('goals')
            ->where('user_id', $user->id)
            ->orderBy('target_date')
            ->get(['uuid', 'title', 'progress', 'status'])
            ->map(fn (object $goal): array => [
                'id' => $goal->uuid,
                'title' => $goal->title,
                'progress' => (int) $goal->progress,
                'status' => $goal->status,
            ])
            ->all();

        $habitRows = DB::table('habits')
            ->leftJoin('habit_logs', function ($join) use ($start, $endExclusive, $user): void {
                $join->on('habit_logs.habit_id', '=', 'habits.id')
                    ->where('habit_logs.user_id', '=', $user->id)
                    ->where('habit_logs.log_date', '>=', $start->toDateString())
                    ->where('habit_logs.log_date', '<', $endExclusive->toDateString());
            })
            ->where('habits.user_id', $user->id)
            ->groupBy('habits.id', 'habits.uuid', 'habits.name')
            ->get([
                'habits.uuid',
                'habits.name',
                DB::raw('COUNT(habit_logs.id) AS logged_days'),
                DB::raw('SUM(CASE WHEN habit_logs.completed = 1 THEN 1 ELSE 0 END) AS completed_days'),
            ]);
        $periodDays = max(1, $start->diffInDays($endExclusive));
        $habitCompletion = $habitRows->map(fn (object $habit): array => [
            'id' => $habit->uuid,
            'name' => $habit->name,
            'completion_rate' => round((int) $habit->completed_days / $periodDays * 100, 1),
            'completed_days' => (int) $habit->completed_days,
            'logged_days' => (int) $habit->logged_days,
        ])->all();

        $categoryTotal = array_sum($expenseCategories);
        arsort($expenseCategories);
        $expenseCategoryItems = [];
        foreach ($expenseCategories as $name => $amount) {
            $expenseCategoryItems[] = [
                'name' => $name,
                'amount' => round($amount, 4),
                'percentage' => $categoryTotal === 0 ? 0 : round($amount / $categoryTotal * 100, 1),
            ];
        }

        $previousDays = max(1, $start->diffInDays($endExclusive));
        $previousTotals = $this->transactionTotals(
            $user->id,
            $currency,
            $start->subDays($previousDays),
            $start,
        );

        return [
            'period' => $period,
            'start_date' => $start->toDateString(),
            'end_date' => $endExclusive->subDay()->toDateString(),
            'timezone' => $timezone,
            'currency' => $currency,
            'task_completion' => [
                'available' => true,
                'total' => $taskRows->count(),
                'completed' => $taskCompleted,
                'pending' => $taskPending,
                'overdue' => $taskOverdue,
                'trend' => array_map(
                    fn (string $key, int $completed): array => [
                        'date' => $bucketDates[$key],
                        'completed' => $completed,
                        'total' => $taskRows->filter(function (object $task) use ($key, $isYear, $timezone): bool {
                            $date = CarbonImmutable::parse($task->due_at, 'UTC')->setTimezone($timezone);

                            return ($isYear ? $date->format('Y-m') : $date->toDateString()) === $key;
                        })->count(),
                    ],
                    array_keys($completedByBucket),
                    array_values($completedByBucket),
                ),
            ],
            'income_expense' => [
                'available' => true,
                'labels' => $labels,
                'datasets' => [
                    ['name' => 'Income', 'data' => array_values($incomeByBucket)],
                    ['name' => 'Expense', 'data' => array_values($expenseByBucket)],
                ],
                'total_income' => round($incomeTotal, 4),
                'total_expenses' => round($expenseTotal, 4),
                'net_amount' => round($incomeTotal - $expenseTotal, 4),
                'previous_period' => [
                    'income' => $previousTotals->income ?? 0,
                    'expenses' => $previousTotals->expenses ?? 0,
                ],
            ],
            'expense_by_category' => [
                'available' => true,
                'items' => $expenseCategoryItems,
            ],
            'goal_progress' => [
                'available' => true,
                'items' => $goalProgress,
            ],
            'habit_completion' => [
                'available' => true,
                'items' => $habitCompletion,
            ],
        ];
    }

    private function transactionTotals(
        int $userId,
        string $currency,
        CarbonImmutable $start,
        CarbonImmutable $end,
    ): object {
        return DB::table('transactions')
            ->where('user_id', $userId)
            ->where('currency', $currency)
            ->where('occurred_at', '>=', $this->utc($start))
            ->where('occurred_at', '<', $this->utc($end))
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS income")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS expenses")
            ->first();
    }

    private function utc(CarbonImmutable $date): string
    {
        return $date->utc()->toDateTimeString();
    }
}

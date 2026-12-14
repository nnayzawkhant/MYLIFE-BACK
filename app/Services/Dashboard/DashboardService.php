<?php

namespace App\Services\Dashboard;

use App\Models\User;
use App\Repositories\Contracts\DashboardRepositoryInterface;
use App\Services\Calendar\EventService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function __construct(
        private readonly DashboardRepositoryInterface $dashboard,
        private readonly DashboardAnalyticsService $analytics,
        private readonly EventService $events,
    ) {}

    public function dashboard(User $user, ?string $timezone = null): array
    {
        $context = $this->dashboard->getUserContext($user);
        $timezone = $timezone ?? $context['timezone'];
        $now = CarbonImmutable::now($timezone);

        return [
            'summary' => $this->summaryData($user, $context, $now),
            'today' => $this->todayData($user, $now, $timezone),
            'upcoming' => $this->upcomingData(
                $user,
                $now,
                $now->addDays(6)->endOfDay(),
                10,
                null,
                $timezone,
            ),
            'finance' => $this->financeData($user, $context, $now),
            'goals' => $this->goalsData($user),
            'habits' => $this->habitsData($user, $now),
            'activities' => $this->activitiesData($user, 1, 10, $timezone),
            'analytics' => $this->analytics->build(
                $user,
                'week',
                $timezone,
                $context['currency'],
            ),
            'availability' => $this->availability(),
        ];
    }

    public function summary(User $user, ?string $timezone = null): array
    {
        $context = $this->dashboard->getUserContext($user);
        $now = CarbonImmutable::now($timezone ?? $context['timezone']);

        return $this->summaryData($user, $context, $now);
    }

    public function today(
        User $user,
        ?string $date = null,
        ?string $timezone = null,
    ): array {
        $context = $this->dashboard->getUserContext($user);
        $timezone = $timezone ?? $context['timezone'];
        $day = $date === null
            ? CarbonImmutable::now($timezone)
            : CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone);

        return $this->todayData($user, $day, $timezone);
    }

    public function upcoming(
        User $user,
        ?string $startDate = null,
        ?string $endDate = null,
        int $limit = 10,
        ?string $type = null,
        ?string $timezone = null,
    ): array {
        $context = $this->dashboard->getUserContext($user);
        $timezone = $timezone ?? $context['timezone'];
        $now = CarbonImmutable::now($timezone);
        $start = $startDate === null
            ? $now
            : CarbonImmutable::createFromFormat('!Y-m-d', $startDate, $timezone);
        $end = $endDate === null
            ? $start->addDays(6)
            : CarbonImmutable::createFromFormat('!Y-m-d', $endDate, $timezone);

        return $this->upcomingData(
            $user,
            $start->startOfDay(),
            $end->endOfDay(),
            $limit,
            $type,
            $timezone,
        );
    }

    public function finance(User $user): array
    {
        $context = $this->dashboard->getUserContext($user);

        return $this->financeData($user, $context, CarbonImmutable::now($context['timezone']));
    }

    public function goals(User $user): array
    {
        return $this->goalsData($user);
    }

    public function habits(User $user): array
    {
        $context = $this->dashboard->getUserContext($user);
        $now = CarbonImmutable::now($context['timezone']);

        return $this->habitsData($user, $now);
    }

    public function activities(User $user, int $page = 1, int $perPage = 15): array
    {
        $context = $this->dashboard->getUserContext($user);

        return $this->activitiesData(
            $user,
            $page,
            $perPage,
            $context['timezone'],
        );
    }

    public function analytics(
        User $user,
        string $period = 'week',
        ?string $startDate = null,
        ?string $endDate = null,
        ?string $timezone = null,
        ?string $currency = null,
    ): array {
        $context = $this->dashboard->getUserContext($user);

        return $this->analytics->build(
            $user,
            $period,
            $timezone ?? $context['timezone'],
            $currency ?? $context['currency'],
            $startDate,
            $endDate,
        );
    }

    private function summaryData(User $user, array $context, CarbonImmutable $now): array
    {
        $nowUtc = $this->utc($now);
        $startOfDayUtc = $this->utc($now->startOfDay());
        $endOfDayUtc = $this->utc($now->addDay()->startOfDay());
        $nowUtc = $this->utc($now);
        $upcomingEndUtc = $this->utc($now->startOfDay()->addDays(7));

        $tasks = DB::table('tasks')
            ->where('user_id', $user->id)
            ->whereNull('deleted_at')
            ->whereNull('parent_task_id');
        $taskCounts = (clone $tasks)
            ->selectRaw("SUM(CASE WHEN status != 'cancelled' THEN 1 ELSE 0 END) AS total")
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed")
            ->selectRaw("SUM(CASE WHEN status IN ('pending', 'in_progress') THEN 1 ELSE 0 END) AS pending")
            ->selectRaw("SUM(CASE WHEN status IN ('pending', 'in_progress') AND due_at < ? THEN 1 ELSE 0 END) AS overdue", [$nowUtc])
            ->first();
        $totalTasks = (int) ($taskCounts->total ?? 0);
        $completedTasks = (int) ($taskCounts->completed ?? 0);
        $pendingTasks = (int) ($taskCounts->pending ?? 0);

        $todayEvents = count($this->events->occurrencesBetween(
            $user,
            CarbonImmutable::parse($startOfDayUtc, 'UTC'),
            CarbonImmutable::parse($endOfDayUtc, 'UTC'),
        ));
        $upcomingEvents = count($this->events->occurrencesBetween(
            $user,
            CarbonImmutable::parse($nowUtc, 'UTC'),
            CarbonImmutable::parse($upcomingEndUtc, 'UTC'),
        ));
        $pendingReminders = DB::table('reminders')
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->count();
        $goals = DB::table('goals')->where('user_id', $user->id);
        $goalStats = (clone $goals)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed")
            ->selectRaw('COALESCE(AVG(progress), 0) AS average_progress')
            ->first();
        $totalHabits = DB::table('habits')->where('user_id', $user->id)->count();
        $completedHabitsToday = DB::table('habit_logs')
            ->where('user_id', $user->id)
            ->where('log_date', $now->toDateString())
            ->where('completed', true)
            ->count();

        return [
            'date' => $now->toDateString(),
            'timezone' => $now->getTimezone()->getName(),
            'greeting_period' => $now->hour < 12 ? 'morning' : ($now->hour < 18 ? 'afternoon' : 'evening'),
            'user' => [
                'name' => $context['name'],
                'avatar_url' => $context['avatar_url'],
                'avatar_version' => $context['avatar_version'],
            ],
            'tasks' => [
                'available' => true,
                'total' => $totalTasks,
                'completed' => $completedTasks,
                'pending' => $pendingTasks,
                'overdue' => (int) ($taskCounts->overdue ?? 0),
                'completion_rate' => $totalTasks === 0 ? 0 : round($completedTasks / $totalTasks * 100, 1),
            ],
            'events' => [
                'available' => true,
                'today' => $todayEvents,
                'upcoming' => $upcomingEvents,
            ],
            'reminders' => [
                'available' => true,
                'pending' => $pendingReminders,
            ],
            'goals' => [
                'available' => true,
                'total' => (int) ($goalStats->total ?? 0),
                'completed' => (int) ($goalStats->completed ?? 0),
                'average_progress' => round((float) ($goalStats->average_progress ?? 0), 1),
            ],
            'habits' => [
                'available' => true,
                'total' => $totalHabits,
                'completed_today' => $completedHabitsToday,
            ],
        ];
    }

    private function todayData(User $user, CarbonImmutable $day, string $timezone): array
    {
        $startUtc = $this->utc($day->startOfDay());
        $endUtc = $this->utc($day->addDay()->startOfDay());

        $tasks = DB::table('tasks')
            ->where('tasks.user_id', $user->id)
            ->whereNull('deleted_at')
            ->whereNull('parent_task_id')
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('due_at')
            ->where('due_at', '>=', $startUtc)
            ->where('due_at', '<', $endUtc)
            ->leftJoin('categories', 'categories.id', '=', 'tasks.category_id')
            ->select('tasks.*', 'categories.name AS category_name')
            ->orderBy('due_at')
            ->get();
        $events = $this->events->occurrencesBetween(
            $user,
            CarbonImmutable::parse($startUtc, 'UTC'),
            CarbonImmutable::parse($endUtc, 'UTC'),
        );
        $reminders = DB::table('reminders')
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->where('remind_at', '>=', $startUtc)
            ->where('remind_at', '<', $endUtc)
            ->orderBy('remind_at')
            ->get();
        $completed = $tasks->where('status', 'completed')->count();

        return [
            'date' => $day->toDateString(),
            'timezone' => $timezone,
            'tasks' => [
                'available' => true,
                'items' => $tasks->map(fn (object $item): array => $this->taskItem($item, $timezone))->values()->all(),
                'completed' => $completed,
                'remaining' => $tasks->count() - $completed,
            ],
            'events' => [
                'available' => true,
                'items' => array_map(fn (array $item): array => $this->calendarEventItem($item, $timezone), $events),
            ],
            'reminders' => [
                'available' => true,
                'items' => $reminders->map(fn (object $item): array => $this->reminderItem($item, $timezone))->values()->all(),
            ],
        ];
    }

    private function upcomingData(
        User $user,
        CarbonImmutable $start,
        CarbonImmutable $end,
        int $limit,
        ?string $type,
        string $timezone,
    ): array {
        $startUtc = $this->utc($start);
        $endUtc = $this->utc($end);
        $items = [];
        $includeTasks = $type === null || $type === 'tasks';
        $includeEvents = $type === null || $type === 'events';
        $includeReminders = $type === null || $type === 'reminders';

        if ($includeTasks) {
            $items = array_merge($items, DB::table('tasks')
                ->where('tasks.user_id', $user->id)
                ->whereNull('deleted_at')
                ->whereNull('parent_task_id')
                ->whereIn('status', ['pending', 'in_progress'])
                ->whereNotNull('due_at')
                ->whereBetween('due_at', [$startUtc, $endUtc])
                ->leftJoin('categories', 'categories.id', '=', 'tasks.category_id')
                ->select('tasks.*', 'categories.name AS category_name')
                ->get()
                ->map(fn (object $item): array => $this->taskItem($item, $timezone))
                ->all());
        }
        if ($includeEvents) {
            $items = array_merge($items, array_map(
                fn (array $item): array => $this->calendarEventItem($item, $timezone),
                $this->events->occurrencesBetween(
                    $user,
                    CarbonImmutable::parse($startUtc, 'UTC'),
                    CarbonImmutable::parse($endUtc, 'UTC'),
                ),
            ));
        }
        if ($includeReminders) {
            $items = array_merge($items, DB::table('reminders')
                ->where('user_id', $user->id)
                ->where('status', 'pending')
                ->whereBetween('remind_at', [$startUtc, $endUtc])
                ->get()
                ->map(fn (object $item): array => $this->reminderItem($item, $timezone))
                ->all());
        }

        usort($items, fn (array $first, array $second): int => strcmp($first['_sort_at'], $second['_sort_at']));
        $items = array_slice($items, 0, $limit);
        foreach ($items as &$item) {
            unset($item['_sort_at']);
        }

        return [
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'timezone' => $timezone,
            'limit' => $limit,
            'type' => $type,
            'availability' => [
                'tasks' => true,
                'events' => true,
                'reminders' => true,
            ],
            'items' => $items,
        ];
    }

    private function financeData(User $user, array $context, CarbonImmutable $now): array
    {
        $currency = $context['currency'];
        $totals = $this->transactionTotals($user->id, $currency);
        $currentMonthStart = $now->startOfMonth();
        $nextMonthStart = $currentMonthStart->addMonth();
        $previousMonthStart = $currentMonthStart->subMonth();
        $currentMonth = $this->transactionTotals(
            $user->id,
            $currency,
            $currentMonthStart,
            $nextMonthStart,
        );
        $previousMonth = $this->transactionTotals(
            $user->id,
            $currency,
            $previousMonthStart,
            $currentMonthStart,
        );
        $walletTransactionTotals = DB::table('transactions')
            ->whereNull('deleted_at')
            ->select('wallet_id')
            ->selectRaw("SUM(CASE WHEN type = 'income' THEN amount WHEN type = 'expense' THEN -amount ELSE 0 END) AS net")
            ->where('user_id', $user->id)
            ->where('currency', $currency)
            ->groupBy('wallet_id');
        $walletQuery = DB::table('wallets AS w')
            ->leftJoinSub($walletTransactionTotals, 'tx_totals', 'tx_totals.wallet_id', '=', 'w.id')
            ->where('w.user_id', $user->id)
            ->whereNull('w.deleted_at')
            ->where('w.currency', $currency);
        $wallets = (clone $walletQuery)
            ->select('w.uuid', 'w.name', 'w.currency')
            ->selectRaw('w.opening_balance + COALESCE(tx_totals.net, 0) AS balance')
            ->orderBy('w.name')
            ->get()
            ->map(fn (object $wallet): array => [
                'id' => $wallet->uuid,
                'name' => $wallet->name,
                'currency' => $wallet->currency,
                'balance' => $wallet->balance,
            ])
            ->all();
        $totalBalance = (clone $walletQuery)
            ->selectRaw('COALESCE(SUM(w.opening_balance + COALESCE(tx_totals.net, 0)), 0) AS total_balance')
            ->value('total_balance');

        return [
            'available' => true,
            'currency' => $currency,
            'total_balance' => $totalBalance ?? '0',
            'total_income' => $totals->income ?? '0',
            'total_expenses' => $totals->expenses ?? '0',
            'net_cash_flow' => $totals->net ?? '0',
            'current_month' => [
                'income' => $currentMonth->income ?? '0',
                'expenses' => $currentMonth->expenses ?? '0',
            ],
            'previous_month' => [
                'income' => $previousMonth->income ?? '0',
                'expenses' => $previousMonth->expenses ?? '0',
            ],
            'wallets' => $wallets,
        ];
    }

    private function transactionTotals(
        int $userId,
        string $currency,
        ?CarbonImmutable $start = null,
        ?CarbonImmutable $end = null,
    ): object {
        $query = DB::table('transactions')
            ->where('user_id', $userId)
            ->whereNull('deleted_at')
            ->where('currency', $currency);
        if ($start !== null) {
            $query->where('occurred_at', '>=', $this->utc($start));
        }
        if ($end !== null) {
            $query->where('occurred_at', '<', $this->utc($end));
        }

        return $query
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS income")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS expenses")
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'income' THEN amount WHEN type = 'expense' THEN -amount ELSE 0 END), 0) AS net")
            ->first();
    }

    private function goalsData(User $user): array
    {
        $goals = DB::table('goals')
            ->where('user_id', $user->id)
            ->orderBy('target_date')
            ->get();
        $total = $goals->count();

        return [
            'available' => true,
            'total' => $total,
            'completed' => $goals->where('status', 'completed')->count(),
            'average_progress' => $total === 0 ? 0 : round((float) $goals->avg('progress'), 1),
            'items' => $goals->map(fn (object $goal): array => [
                'id' => $goal->uuid,
                'title' => $goal->title,
                'progress' => (int) $goal->progress,
                'status' => $goal->status,
                'target_date' => $goal->target_date,
            ])->all(),
        ];
    }

    private function habitsData(User $user, CarbonImmutable $now): array
    {
        $today = $now->toDateString();
        $habits = DB::table('habits')
            ->where('user_id', $user->id)
            ->orderBy('name')
            ->get();
        $startDate = $now->subDays(6)->toDateString();
        $endDate = $today;
        $logs = DB::table('habit_logs')
            ->where('user_id', $user->id)
            ->whereBetween('log_date', [$startDate, $endDate])
            ->get()
            ->groupBy('habit_id');
        $todayLogs = DB::table('habit_logs')
            ->where('user_id', $user->id)
            ->where('log_date', $endDate)
            ->where('completed', true)
            ->count();

        return [
            'available' => true,
            'total' => $habits->count(),
            'completed_today' => $todayLogs,
            'items' => $habits->map(function (object $habit) use ($logs, $today): array {
                $habitLogs = $logs->get($habit->id, collect());
                $rate = round($habitLogs->where('completed', true)->count() / 7 * 100, 1);

                return [
                    'id' => $habit->uuid,
                    'name' => $habit->name,
                    'frequency' => $habit->frequency,
                    'completed_today' => $habitLogs->contains(
                        fn (object $log): bool => $log->log_date === $today && (bool) $log->completed,
                    ),
                    'completion_rate' => $rate,
                ];
            })->all(),
        ];
    }

    private function activitiesData(User $user, int $page, int $perPage, string $timezone): array
    {
        $query = DB::table('activities')->where('user_id', $user->id);
        $total = (clone $query)->count();
        $items = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get()
            ->map(fn (object $activity): array => [
                'id' => $activity->uuid,
                'type' => $activity->type,
                'description' => $activity->description,
                'created_at' => $this->localDateTime($activity->created_at, $timezone),
            ])
            ->all();

        return [
            'available' => true,
            'items' => $items,
            'pagination' => [
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($total / $perPage)),
                'per_page' => $perPage,
                'total' => $total,
            ],
        ];
    }

    private function taskItem(object $task, string $timezone): array
    {
        return [
            'id' => $task->uuid,
            'type' => 'task',
            'title' => $task->title,
            'starts_at' => null,
            'due_at' => $this->localDateTime($task->due_at, $timezone),
            'priority' => $task->priority,
            'status' => $task->status,
            'category' => $task->category_name ?? $task->category,
            'location' => null,
            '_sort_at' => $task->due_at,
        ];
    }

    private function calendarEventItem(array $event, string $timezone): array
    {
        return [
            'id' => $event['source_uuid'],
            'type' => 'event',
            'title' => $event['title'],
            'starts_at' => $this->localDateTime($event['starts_at']->toIso8601String(), $timezone),
            'due_at' => null,
            'priority' => null,
            'status' => $event['status'],
            'category' => $event['category_name'],
            'location' => $event['location'],
            '_sort_at' => $event['starts_at']->toIso8601String(),
        ];
    }

    private function reminderItem(object $reminder, string $timezone): array
    {
        return [
            'id' => $reminder->uuid,
            'type' => 'reminder',
            'title' => $reminder->title,
            'starts_at' => null,
            'due_at' => $this->localDateTime($reminder->remind_at, $timezone),
            'priority' => null,
            'status' => $reminder->status,
            'category' => null,
            'location' => null,
            '_sort_at' => $reminder->remind_at,
        ];
    }

    private function localDateTime(?string $value, string $timezone): ?string
    {
        return $value === null
            ? null
            : CarbonImmutable::parse($value, 'UTC')->setTimezone($timezone)->toIso8601String();
    }

    private function utc(CarbonImmutable $date): string
    {
        return $date->utc()->toDateTimeString();
    }

    private function availability(): array
    {
        return [
            'tasks' => true,
            'events' => true,
            'reminders' => true,
            'finance' => true,
            'goals' => true,
            'habits' => true,
            'activities' => true,
        ];
    }
}

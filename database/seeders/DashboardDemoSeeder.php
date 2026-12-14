<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\UserPreference;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class DashboardDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Dashboard demo data is restricted to local and testing environments.');
        }

        DB::transaction(function (): void {
            $user = User::firstOrCreate(
                ['email' => 'demo@example.com'],
                [
                    'uuid' => (string) Str::uuid(),
                    'name' => 'Demo User',
                    'password' => 'password',
                    'email_verified_at' => now(),
                    'status' => 'active',
                ],
            );

            $profile = $user->profile()->first();
            $profileAttributes = [
                'first_name' => 'Demo',
                'last_name' => 'User',
                'display_name' => 'Demo User',
                'city' => 'Yangon',
                'country' => 'Myanmar',
                'timezone' => 'Asia/Yangon',
            ];
            if ($profile === null) {
                $user->profile()->create([
                    'uuid' => (string) Str::uuid(),
                    ...$profileAttributes,
                ]);
            } else {
                $profile->update($profileAttributes);
            }

            UserPreference::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'language' => 'en',
                    'theme' => 'light',
                    'currency' => 'MMK',
                    'timezone' => 'Asia/Yangon',
                ],
            );

            $this->seedTasks($user->id);
            $this->seedEvents($user->id);
            $this->seedReminders($user->id);
            $wallets = $this->seedWallets($user->id);
            $this->seedTransactions($user->id, $wallets);
            $this->seedGoals($user->id);
            $habits = $this->seedHabits($user->id);
            $this->seedHabitLogs($user->id, $habits);
            $this->seedActivities($user->id);
        });
    }

    private function seedTasks(int $userId): void
    {
        $titles = [
            'Review weekly priorities',
            'Submit project proposal',
            'Pay internet bill',
            'Prepare team presentation',
            'Organize work documents',
            'Call the dentist',
            'Read 20 pages',
            'Plan next week',
            'Finish budget review',
            'Reply to client email',
            'Buy groceries',
            'Back up laptop files',
            'Schedule a health check',
            'Update portfolio',
            'Clean the workspace',
            'Renew bus card',
            'Review monthly expenses',
            'Prepare lunch for tomorrow',
            'Water the plants',
            'Book weekend transport',
            'Complete online lesson',
            'Sort saved receipts',
            'Send project status',
            'Plan family dinner',
            'Check subscription renewals',
        ];
        $dueOffsets = [-10, -8, -6, -5, -3, -1, 0, 0, -4, -2, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 12, 14, 17, 21, 28];
        $categories = ['Work', 'Personal', 'Finance', 'Health', 'Home'];
        $now = CarbonImmutable::now('Asia/Yangon');

        foreach ($titles as $index => $title) {
            $dueAt = $now->addDays($dueOffsets[$index])->setTime(17, 0);
            $completed = $index < 8;
            $this->upsert('tasks', $userId, 'title', $title, [
                'category' => $categories[$index % count($categories)],
                'priority' => ['high', 'medium', 'low'][$index % 3],
                'status' => $completed ? 'completed' : 'pending',
                'due_at' => $this->utc($dueAt),
                'completed_at' => $completed ? $this->utc($dueAt->min($now)) : null,
            ]);
        }
    }

    private function seedEvents(int $userId): void
    {
        $events = [
            ['Weekly planning', -1, 'Work', 'Home'],
            ['Project check-in', 0, 'Work', 'Video call'],
            ['Lunch with May', 0, 'Personal', 'Downtown'],
            ['Design review', 1, 'Work', 'Meeting room 2'],
            ['Gym session', 2, 'Health', 'City Fitness'],
            ['Family visit', 3, 'Personal', 'Family home'],
            ['Budget catch-up', 5, 'Finance', 'Home'],
            ['Weekend market', 7, 'Personal', 'Bogyoke Market'],
        ];
        $now = CarbonImmutable::now('Asia/Yangon');

        foreach ($events as $index => [$title, $dayOffset, $category, $location]) {
            $startsAt = $now->startOfDay()->addDays($dayOffset)->setTime(10 + ($index % 6), 0);
            $this->upsert('events', $userId, 'title', $title, [
                'category' => $category,
                'location' => $location,
                'starts_at' => $this->utc($startsAt),
                'ends_at' => $this->utc($startsAt->addHour()),
            ]);
        }
    }

    private function seedReminders(int $userId): void
    {
        $reminders = [
            ['Pick up medication', -1, 'pending'],
            ['Pay electricity bill', 0, 'pending'],
            ['Send birthday message', 0, 'pending'],
            ['Bring documents', 1, 'pending'],
            ['Water balcony plants', 2, 'pending'],
            ['Review insurance renewal', 3, 'pending'],
            ['Collect parcel', 5, 'pending'],
            ['Back up phone photos', 7, 'completed'],
        ];
        $now = CarbonImmutable::now('Asia/Yangon');

        foreach ($reminders as [$title, $dayOffset, $status]) {
            $remindAt = $now->startOfDay()->addDays($dayOffset)->setTime(16, 0);
            $this->upsert('reminders', $userId, 'title', $title, [
                'status' => $status,
                'remind_at' => $this->utc($remindAt),
                'completed_at' => $status === 'completed' ? $this->utc($now) : null,
            ]);
        }
    }

    private function seedWallets(int $userId): array
    {
        $wallets = [];
        foreach ([
            ['Everyday Wallet', 'MMK', '50000.0000'],
            ['Savings Wallet', 'MMK', '250000.0000'],
        ] as [$name, $currency, $openingBalance]) {
            $this->upsert('wallets', $userId, 'name', $name, [
                'currency' => $currency,
                'opening_balance' => $openingBalance,
            ]);
            $wallets[$name] = DB::table('wallets')
                ->where('user_id', $userId)
                ->where('name', $name)
                ->value('id');
        }

        return $wallets;
    }

    private function seedTransactions(int $userId, array $wallets): void
    {
        $transactions = [
            ['Salary deposit', 'income', 'Salary', '1800000.0000', 0, 'Everyday Wallet'],
            ['Grocery shopping', 'expense', 'Food', '38500.0000', 0, 'Everyday Wallet'],
            ['Bus and taxi', 'expense', 'Transport', '12000.0000', 1, 'Everyday Wallet'],
            ['Freelance design payment', 'income', 'Freelance', '250000.0000', 2, 'Savings Wallet'],
            ['Coffee with a friend', 'expense', 'Food', '9500.0000', 2, 'Everyday Wallet'],
            ['Electricity bill', 'expense', 'Utilities', '42000.0000', 3, 'Everyday Wallet'],
            ['Book purchase', 'expense', 'Education', '18000.0000', 4, 'Everyday Wallet'],
            ['Mobile top-up', 'expense', 'Utilities', '10000.0000', 5, 'Everyday Wallet'],
            ['Weekend tutoring', 'income', 'Freelance', '80000.0000', 6, 'Savings Wallet'],
            ['Market vegetables', 'expense', 'Food', '22000.0000', 7, 'Everyday Wallet'],
            ['Internet subscription', 'expense', 'Utilities', '35000.0000', 8, 'Everyday Wallet'],
            ['Medicine', 'expense', 'Health', '16000.0000', 10, 'Everyday Wallet'],
            ['Monthly salary', 'income', 'Salary', '1800000.0000', 14, 'Everyday Wallet'],
            ['Restaurant dinner', 'expense', 'Food', '56000.0000', 15, 'Everyday Wallet'],
            ['Home supplies', 'expense', 'Home', '44000.0000', 20, 'Everyday Wallet'],
            ['Transport card', 'expense', 'Transport', '25000.0000', 25, 'Everyday Wallet'],
            ['Online course', 'expense', 'Education', '75000.0000', 32, 'Everyday Wallet'],
            ['Freelance illustration', 'income', 'Freelance', '160000.0000', 38, 'Savings Wallet'],
            ['Water bill', 'expense', 'Utilities', '12500.0000', 45, 'Everyday Wallet'],
            ['Savings interest', 'income', 'Interest', '5000.0000', 55, 'Savings Wallet'],
        ];
        $now = CarbonImmutable::now('Asia/Yangon');

        foreach ($transactions as $index => [$description, $type, $category, $amount, $daysAgo, $wallet]) {
            $this->upsert('transactions', $userId, 'description', $description, [
                'wallet_id' => $wallets[$wallet],
                'type' => $type,
                'category' => $category,
                'currency' => 'MMK',
                'amount' => $amount,
                'occurred_at' => $this->utc($now->subDays($daysAgo)->setTime(9 + ($index % 9), 15)),
            ]);
        }
    }

    private function seedGoals(int $userId): void
    {
        $goals = [
            ['Build an emergency fund', 45, 'active'],
            ['Read 12 books', 58, 'active'],
            ['Complete a design course', 100, 'completed'],
            ['Exercise consistently', 35, 'active'],
            ['Save for a new laptop', 62, 'active'],
            ['Improve cooking skills', 25, 'active'],
            ['Organize digital photos', 80, 'active'],
            ['Take a weekend trip', 10, 'active'],
        ];

        foreach ($goals as [$title, $progress, $status]) {
            $this->upsert('goals', $userId, 'title', $title, [
                'progress' => $progress,
                'status' => $status,
                'target_date' => CarbonImmutable::now()->addMonths(2)->toDateString(),
            ]);
        }
    }

    private function seedHabits(int $userId): array
    {
        $habits = [];
        foreach (['Morning walk', 'Read before bed', 'Drink enough water', 'Stretch break', 'Write a journal'] as $name) {
            $this->upsert('habits', $userId, 'name', $name, ['frequency' => 'daily']);
            $habits[$name] = DB::table('habits')
                ->where('user_id', $userId)
                ->where('name', $name)
                ->value('id');
        }

        return $habits;
    }

    private function seedHabitLogs(int $userId, array $habits): void
    {
        $today = CarbonImmutable::now('Asia/Yangon')->startOfDay();
        foreach (array_values($habits) as $habitIndex => $habitId) {
            for ($daysAgo = 0; $daysAgo < 4; $daysAgo++) {
                $date = $today->subDays($daysAgo)->toDateString();
                $this->upsert('habit_logs', $userId, 'habit_id', $habitId, [
                    'log_date' => $date,
                    'completed' => ($habitIndex + $daysAgo) % 4 !== 0,
                ], ['log_date' => $date]);
            }
        }
    }

    private function seedActivities(int $userId): void
    {
        $activities = [
            ['task', 'Completed “Review weekly priorities”', 0],
            ['finance', 'Recorded a grocery expense', 1],
            ['habit', 'Completed “Morning walk”', 2],
            ['goal', 'Updated “Build an emergency fund” progress', 3],
        ];

        foreach ($activities as [$type, $description, $minutesAgo]) {
            $createdAt = CarbonImmutable::now('Asia/Yangon')->subMinutes($minutesAgo * 30);
            $this->upsert('activities', $userId, 'description', $description, [
                'type' => $type,
                'created_at' => $this->utc($createdAt),
            ]);
        }
    }

    private function upsert(
        string $table,
        int $userId,
        string $key,
        string|int $value,
        array $attributes,
        array $extraKeys = [],
    ): void {
        $query = DB::table($table)->where('user_id', $userId)->where($key, $value);
        foreach ($extraKeys as $extraKey => $extraValue) {
            $query->where($extraKey, $extraValue);
        }
        $existing = $query->first();
        $now = $this->utc(CarbonImmutable::now());

        $values = [
            'uuid' => $existing->uuid ?? (string) Str::uuid(),
            ...$attributes,
            'updated_at' => $now,
        ];
        if ($existing === null) {
            $values['created_at'] = $now;
        }

        $query->updateOrInsert(
            ['user_id' => $userId, $key => $value, ...$extraKeys],
            $values,
        );
    }

    private function utc(CarbonImmutable $date): string
    {
        return $date->utc()->toDateTimeString();
    }
}

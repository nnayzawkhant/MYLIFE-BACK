<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_demo_seeder_is_repeatable_and_populates_the_dashboard(): void
    {
        $this->travelTo(Carbon::parse('2026-12-13 12:00:00', 'UTC'));

        $this->seed();
        $this->seed();

        $recordCount = collect([
            'tasks',
            'events',
            'reminders',
            'wallets',
            'transactions',
            'goals',
            'habits',
            'habit_logs',
            'activities',
        ])->sum(fn (string $table): int => DB::table($table)->count());

        $this->assertSame(100, $recordCount);

        $user = User::where('email', 'demo@example.com')->firstOrFail();
        $this->postJson('/api/v1/auth/login', [
            'login' => 'demo@example.com',
            'password' => 'password',
        ])->assertOk()
            ->assertJsonPath('success', true);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.availability.tasks', true)
            ->assertJsonPath('data.summary.tasks.total', 25)
            ->assertJsonPath('data.summary.tasks.completed', 8)
            ->assertJsonPath('data.summary.tasks.overdue', 2)
            ->assertJsonPath('data.summary.goals.total', 8)
            ->assertJsonPath('data.summary.habits.total', 5)
            ->assertJsonPath('data.finance.available', true)
            ->assertJsonCount(2, 'data.finance.wallets')
            ->assertJsonCount(2, 'data.today.tasks.items')
            ->assertJsonCount(2, 'data.today.events.items')
            ->assertJsonCount(2, 'data.today.reminders.items')
            ->assertJsonCount(10, 'data.upcoming.items')
            ->assertJsonPath('data.goals.available', true)
            ->assertJsonPath('data.habits.available', true)
            ->assertJsonPath('data.activities.pagination.total', 4)
            ->assertJsonCount(7, 'data.analytics.income_expense.labels')
            ->assertJsonPath('data.analytics.expense_by_category.available', true);
    }

    public function test_demo_records_are_not_visible_to_another_account(): void
    {
        $this->seed();
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.summary.tasks.total', 0)
            ->assertJsonPath('data.goals.total', 0)
            ->assertJsonPath('data.habits.total', 0)
            ->assertJsonPath('data.activities.pagination.total', 0)
            ->assertJsonPath('data.finance.wallets', []);
    }
}

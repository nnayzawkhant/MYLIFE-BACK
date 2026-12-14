<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Models\UserPreference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_endpoints_require_authentication(): void
    {
        foreach ([
            '/api/v1/dashboard',
            '/api/v1/dashboard/summary',
            '/api/v1/dashboard/today',
            '/api/v1/dashboard/upcoming',
            '/api/v1/dashboard/finance',
            '/api/v1/dashboard/goals',
            '/api/v1/dashboard/habits',
            '/api/v1/dashboard/activities',
            '/api/v1/dashboard/analytics',
        ] as $uri) {
            $this->getJson($uri)->assertUnauthorized();
        }
    }

    public function test_dashboard_returns_the_authenticated_users_profile_and_timezone(): void
    {
        $this->travelTo(Carbon::parse('2026-12-12 18:00:00', 'UTC'));

        $user = User::factory()->create(['name' => 'Account Name']);
        $user->profile()->create(['display_name' => 'Profile Name']);
        UserPreference::create([
            'user_id' => $user->id,
            'timezone' => 'Asia/Tokyo',
            'currency' => 'JPY',
        ]);
        User::factory()->create(['name' => 'Another Account']);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('data.date', '2026-12-13')
            ->assertJsonPath('data.timezone', 'Asia/Tokyo')
            ->assertJsonPath('data.user.name', 'Profile Name')
            ->assertJsonPath('data.tasks.available', true)
            ->assertJsonPath('data.tasks.total', 0)
            ->assertJsonMissing(['name' => 'Another Account']);
    }

    public function test_combined_dashboard_returns_available_empty_sources_for_a_new_user(): void
    {
        Sanctum::actingAs(User::factory()->create(['name' => 'Dashboard User']));

        $this->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.summary.user.name', 'Dashboard User')
            ->assertJsonPath('data.availability.tasks', true)
            ->assertJsonPath('data.availability.finance', true)
            ->assertJsonPath('data.today.tasks.items', [])
            ->assertJsonPath('data.finance.total_balance', 0)
            ->assertJsonPath('data.analytics.income_expense.available', true)
            ->assertJsonCount(7, 'data.analytics.income_expense.datasets.0.data');
    }

    public function test_today_and_upcoming_accept_validated_date_filters_without_fake_items(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/dashboard/today?date=2026-12-25&timezone=Asia%2FYangon')
            ->assertOk()
            ->assertJsonPath('data.date', '2026-12-25')
            ->assertJsonPath('data.tasks.available', true)
            ->assertJsonPath('data.tasks.items', [])
            ->assertJsonPath('data.events.items', []);

        $this->getJson('/api/v1/dashboard/upcoming?start_date=2026-12-20&end_date=2026-12-27&type=events&limit=5')
            ->assertOk()
            ->assertJsonPath('data.start_date', '2026-12-20')
            ->assertJsonPath('data.end_date', '2026-12-27')
            ->assertJsonPath('data.type', 'events')
            ->assertJsonPath('data.limit', 5)
            ->assertJsonPath('data.items', []);

        $this->getJson('/api/v1/dashboard/upcoming?start_date=2026-01-01&end_date=2027-01-10')
            ->assertUnprocessable();
        $this->getJson('/api/v1/dashboard/upcoming?start_date=bad-date&end_date=also-bad')
            ->assertUnprocessable();
    }

    public function test_finance_goals_habits_and_activities_are_scoped_to_the_authenticated_user(): void
    {
        $user = User::factory()->create();
        UserPreference::create([
            'user_id' => $user->id,
            'currency' => 'JPY',
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/dashboard/finance')
            ->assertOk()
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.currency', 'JPY')
            ->assertJsonPath('data.total_balance', 0)
            ->assertJsonPath('data.wallets', []);

        $otherUser = User::factory()->create();
        UserPreference::create([
            'user_id' => $otherUser->id,
            'currency' => 'USD',
        ]);
        Sanctum::actingAs($otherUser);
        $this->getJson('/api/v1/dashboard/finance')
            ->assertOk()
            ->assertJsonPath('data.currency', 'USD');

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/dashboard/goals')
            ->assertOk()
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.items', []);

        $this->getJson('/api/v1/dashboard/habits')
            ->assertOk()
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.items', []);

        $this->getJson('/api/v1/dashboard/activities?page=2&per_page=5')
            ->assertOk()
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.pagination.current_page', 2)
            ->assertJsonPath('data.pagination.per_page', 5)
            ->assertJsonPath('data.items', []);
    }

    public function test_analytics_periods_use_timezone_boundaries_and_validate_custom_ranges(): void
    {
        $this->travelTo(Carbon::parse('2026-12-12 18:00:00', 'UTC'));
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/dashboard/analytics?period=week&timezone=Asia%2FTokyo')
            ->assertOk()
            ->assertJsonPath('data.period', 'week')
            ->assertJsonPath('data.start_date', '2026-12-07')
            ->assertJsonPath('data.end_date', '2026-12-13')
            ->assertJsonPath('data.income_expense.available', true)
            ->assertJsonCount(7, 'data.income_expense.datasets.0.data');

        $this->getJson('/api/v1/dashboard/analytics?period=custom&start_date=2026-12-01&end_date=2026-12-12&timezone=Asia%2FYangon')
            ->assertOk()
            ->assertJsonPath('data.start_date', '2026-12-01')
            ->assertJsonPath('data.end_date', '2026-12-12')
            ->assertJsonPath('data.timezone', 'Asia/Yangon');

        $this->getJson('/api/v1/dashboard/analytics?period=custom&start_date=2025-01-01&end_date=2026-02-01')
            ->assertUnprocessable();

        $this->getJson('/api/v1/dashboard/analytics?period=custom&start_date=2026-12-20&end_date=2026-12-01')
            ->assertUnprocessable();

        $this->getJson('/api/v1/dashboard/analytics?period=custom&start_date=invalid&end_date=invalid')
            ->assertUnprocessable();
    }
}

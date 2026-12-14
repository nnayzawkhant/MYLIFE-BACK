<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CalendarApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_events_support_crud_categories_tags_and_exclusive_all_day_dates(): void
    {
        $user = User::factory()->create();
        $user->preferences()->create(['timezone' => 'Asia/Yangon']);
        Sanctum::actingAs($user);

        $category = $this->postJson('/api/v1/categories', [
            'name' => 'Personal',
            'type' => 'general',
            'color' => '#105C3F',
        ])->assertCreated()->json('data');
        $tag = $this->postJson('/api/v1/tags', ['name' => 'Holiday'])
            ->assertCreated()->json('data');

        $event = $this->postJson('/api/v1/events', [
            'title' => '  Family trip ',
            'category_id' => $category['uuid'],
            'tag_ids' => [$tag['uuid']],
            'start_at' => '2026-12-14',
            'end_at' => '2026-12-16',
            'is_all_day' => true,
        ])->assertCreated()
            ->assertJsonPath('data.title', 'Family trip')
            ->assertJsonPath('data.is_all_day', true)
            ->assertJsonPath('data.category.uuid', $category['uuid'])
            ->assertJsonPath('data.tags.0.uuid', $tag['uuid'])
            ->json('data');

        $this->assertSame('2026-12-13T17:30:00+00:00', $event['start_at']);
        $this->assertSame('2026-12-15T17:30:00+00:00', $event['end_at']);

        $this->putJson('/api/v1/events/'.$event['uuid'], [
            'title' => 'Updated family trip',
            'tag_ids' => [],
        ])->assertOk()
            ->assertJsonPath('data.title', 'Updated family trip')
            ->assertJsonCount(0, 'data.tags');

        $this->getJson('/api/v1/events?search=family')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $event['uuid']);

        $this->deleteJson('/api/v1/events/'.$event['uuid'])
            ->assertOk()
            ->assertJsonPath('data.deleted', true);
        $this->getJson('/api/v1/events/'.$event['uuid'])->assertNotFound();
    }

    public function test_calendar_expands_recurring_events_merges_tasks_and_reports_conflicts(): void
    {
        $user = User::factory()->create();
        $user->preferences()->create(['timezone' => 'Asia/Yangon']);
        Sanctum::actingAs($user);

        $recurring = $this->postJson('/api/v1/events', [
            'title' => 'Weekly planning',
            'start_at' => '2026-12-14T09:00:00+06:30',
            'end_at' => '2026-12-14T10:00:00+06:30',
            'recurrence' => [
                'frequency' => 'weekly',
                'weekdays' => [1],
                'end_date' => '2026-12-28',
            ],
        ])->assertCreated()->json('data');

        $this->postJson('/api/v1/events', [
            'title' => 'Design review',
            'start_at' => '2026-12-14T09:30:00+06:30',
            'end_at' => '2026-12-14T10:30:00+06:30',
        ])->assertCreated();

        $this->postJson('/api/v1/tasks', [
            'title' => 'Prepare notes',
            'start_at' => '2026-12-14T11:00:00+06:30',
            'due_at' => '2026-12-14T11:30:00+06:30',
        ])->assertCreated();

        $this->getJson('/api/v1/calendar/day?date=2026-12-14')
            ->assertOk()
            ->assertJsonCount(3, 'data.items')
            ->assertJsonPath('data.items.0.type', 'event')
            ->assertJsonPath('data.items.2.type', 'task');

        $this->getJson('/api/v1/calendar/month?year=2026&month=12')
            ->assertOk()
            ->assertJsonCount(31, 'data.days')
            ->assertJsonPath('data.days.13.events', 2);

        $this->getJson('/api/v1/events/'.$recurring['uuid'].'/conflicts?start_date=2026-12-14&end_date=2026-12-14')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Design review');
    }

    public function test_event_category_and_tag_ownership_are_enforced(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($owner);
        $ownedCategory = $owner->categories()->create([
            'name' => 'Owned',
            'normalized_name' => 'owned',
            'type' => 'general',
            'is_active' => true,
        ]);
        $otherCategory = $other->categories()->create([
            'name' => 'Private',
            'normalized_name' => 'private',
            'type' => 'general',
            'is_active' => true,
        ]);
        $otherTag = $other->tags()->create([
            'name' => 'Private',
            'normalized_name' => 'private',
        ]);

        $this->postJson('/api/v1/events', [
            'title' => 'Invalid event',
            'category_id' => $ownedCategory->uuid,
            'tag_ids' => [$otherTag->uuid],
            'start_at' => '2026-12-14T09:00:00+06:30',
            'end_at' => '2026-12-14T10:00:00+06:30',
        ])->assertUnprocessable()->assertJsonValidationErrors('tag_uuids');

        $this->postJson('/api/v1/events', [
            'title' => 'Invalid category',
            'category_id' => $otherCategory->uuid,
            'start_at' => '2026-12-14T09:00:00+06:30',
            'end_at' => '2026-12-14T10:00:00+06:30',
        ])->assertUnprocessable()->assertJsonValidationErrors('category_id');
    }

    public function test_monthly_recurrence_clamps_to_the_last_day_of_short_months(): void
    {
        $user = User::factory()->create();
        $user->preferences()->create(['timezone' => 'Asia/Yangon']);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/events', [
            'title' => 'Month end review',
            'start_at' => '2027-01-31T09:00:00+06:30',
            'end_at' => '2027-01-31T10:00:00+06:30',
            'recurrence' => [
                'frequency' => 'monthly',
                'end_date' => '2027-03-31',
            ],
        ])->assertCreated();

        $this->getJson('/api/v1/calendar/agenda?start_date=2027-02-01&end_date=2027-03-31&include_tasks=0')
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.starts_at', '2027-02-28T02:30:00+00:00')
            ->assertJsonPath('data.items.1.starts_at', '2027-03-31T02:30:00+00:00');
    }

    public function test_cancelled_and_deleted_events_are_excluded_from_calendar_items(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $cancelled = $this->postJson('/api/v1/events', [
            'title' => 'Cancelled event',
            'start_at' => '2026-12-14T09:00:00+06:30',
            'end_at' => '2026-12-14T10:00:00+06:30',
        ])->assertCreated()->json('data');
        $deleted = $this->postJson('/api/v1/events', [
            'title' => 'Deleted event',
            'start_at' => '2026-12-14T11:00:00+06:30',
            'end_at' => '2026-12-14T12:00:00+06:30',
        ])->assertCreated()->json('data');

        $this->putJson('/api/v1/events/'.$cancelled['uuid'], [
            'status' => 'cancelled',
        ])->assertOk();
        $this->deleteJson('/api/v1/events/'.$deleted['uuid'])->assertOk();

        $this->getJson('/api/v1/calendar/day?date=2026-12-14&include_tasks=0')
            ->assertOk()
            ->assertJsonCount(0, 'data.items');
    }
}

<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TasksApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_task_routes_require_authentication(): void
    {
        $uuid = (string) Str::uuid();
        $this->getJson('/api/v1/tasks')->assertUnauthorized();
        $this->getJson('/api/v1/tasks/summary')->assertUnauthorized();
        $this->postJson('/api/v1/tasks', [])->assertUnauthorized();
        $this->getJson("/api/v1/tasks/{$uuid}/subtasks")->assertUnauthorized();
    }

    public function test_task_crud_tags_category_priority_and_status_lifecycle(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $category = $this->postJson('/api/v1/categories', [
            'name' => 'Planning',
            'type' => 'tasks',
        ])->assertCreated()->json('data');
        $tag = $this->postJson('/api/v1/tags', [
            'name' => 'Important',
            'color' => '#167D55',
        ])->assertCreated()->json('data');

        $task = $this->postJson('/api/v1/tasks', [
            'title' => '  Plan the week  ',
            'description' => 'Review the next seven days.',
            'priority' => 'high',
            'category_id' => $category['uuid'],
            'tag_ids' => [$tag['uuid']],
            'start_at' => '2026-12-13T09:00:00+06:30',
            'due_at' => '2026-12-13T10:00:00+06:30',
            'estimated_minutes' => 45,
            'is_pinned' => true,
        ])->assertCreated()
            ->assertJsonPath('data.title', 'Plan the week')
            ->assertJsonPath('data.priority', 'high')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.estimated_minutes', 45)
            ->assertJsonPath('data.is_pinned', true)
            ->json('data');
        $this->assertSame($category['uuid'], $task['category']['uuid'] ?? null);
        $this->assertSame($tag['uuid'], $task['tags'][0]['uuid'] ?? null);

        $this->getJson('/api/v1/tasks?search=seven&status=pending&priority=high')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $task['uuid']);

        $this->putJson("/api/v1/tasks/{$task['uuid']}", [
            'title' => 'Plan the month',
            'description' => null,
            'estimated_minutes' => 60,
            'tag_ids' => [],
        ])->assertOk()
            ->assertJsonPath('data.title', 'Plan the month')
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.estimated_minutes', 60)
            ->assertJsonCount(0, 'data.tags');

        $this->postJson("/api/v1/tasks/{$task['uuid']}/complete", [
            'actual_minutes' => 52,
        ])->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.actual_minutes', 52);

        $this->postJson("/api/v1/tasks/{$task['uuid']}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.actual_minutes', 52);

        $this->postJson("/api/v1/tasks/{$task['uuid']}/reopen")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.completed_at', null)
            ->assertJsonPath('data.actual_minutes', null);

        $this->patchJson("/api/v1/tasks/{$task['uuid']}/pin", ['is_pinned' => false])
            ->assertOk()
            ->assertJsonPath('data.is_pinned', false);

        $this->deleteJson("/api/v1/tasks/{$task['uuid']}")
            ->assertOk()
            ->assertJsonPath('data.deleted', true);
        $this->getJson("/api/v1/tasks/{$task['uuid']}")->assertNotFound();
    }

    public function test_subtasks_are_one_level_and_progress_uses_real_records(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $parent = $this->postJson('/api/v1/tasks', [
            'title' => 'Prepare release',
        ])->assertCreated()->json('data');

        $subtask = $this->postJson("/api/v1/tasks/{$parent['uuid']}/subtasks", [
            'title' => 'Write release notes',
            'priority' => 'urgent',
        ])->assertCreated()
            ->assertJsonPath('data.parent_task.uuid', $parent['uuid'])
            ->json('data');

        $this->getJson("/api/v1/tasks/{$parent['uuid']}")
            ->assertOk()
            ->assertJsonPath('data.subtask_progress.completed', 0)
            ->assertJsonPath('data.subtask_progress.total', 1)
            ->assertJsonPath('data.subtask_progress.percentage', 0);

        $this->putJson("/api/v1/tasks/{$parent['uuid']}/subtasks/{$subtask['uuid']}", [
            'title' => 'Finalize release notes',
        ])->assertOk()->assertJsonPath('data.title', 'Finalize release notes');

        $this->postJson("/api/v1/tasks/{$subtask['uuid']}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');
        $this->getJson("/api/v1/tasks/{$parent['uuid']}")
            ->assertOk()
            ->assertJsonPath('data.subtask_progress.completed', 1)
            ->assertJsonPath('data.subtask_progress.percentage', 100);

        $this->postJson("/api/v1/tasks/{$subtask['uuid']}/subtasks", [
            'title' => 'Nested child is invalid',
        ])->assertUnprocessable();

        $this->deleteJson("/api/v1/tasks/{$parent['uuid']}")
            ->assertOk();
        $this->getJson("/api/v1/tasks/{$subtask['uuid']}")
            ->assertNotFound();
    }

    public function test_task_summary_excludes_cancelled_from_completed_and_overdue(): void
    {
        Carbon::setTestNow('2026-12-13 12:00:00 UTC');
        try {
            $user = User::factory()->create();
            $user->preferences()->create(['timezone' => 'Asia/Yangon']);
            Sanctum::actingAs($user);

            $this->postJson('/api/v1/tasks', [
                'title' => 'Past due',
                'due_at' => '2026-12-13T16:00:00+06:30',
            ])->assertCreated();
            $this->postJson('/api/v1/tasks', [
                'title' => 'In progress',
                'status' => 'in_progress',
                'due_at' => '2026-12-13T21:00:00+06:30',
            ])->assertCreated();
            $this->postJson('/api/v1/tasks', [
                'title' => 'Already complete',
                'status' => 'completed',
                'due_at' => '2026-12-12T10:00:00+06:30',
            ])->assertCreated();
            $this->postJson('/api/v1/tasks', [
                'title' => 'Cancelled',
                'status' => 'cancelled',
                'due_at' => '2026-12-12T10:00:00+06:30',
            ])->assertCreated();

            $this->getJson('/api/v1/tasks/summary')
                ->assertOk()
                ->assertJsonPath('data.total_tasks', 4)
                ->assertJsonPath('data.pending_tasks', 1)
                ->assertJsonPath('data.in_progress_tasks', 1)
                ->assertJsonPath('data.completed_tasks', 1)
                ->assertJsonPath('data.cancelled_tasks', 1)
                ->assertJsonPath('data.overdue_tasks', 1)
                ->assertJsonPath('data.due_today_tasks', 1);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_task_ownership_and_relationship_validation_are_enforced(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        Sanctum::actingAs($owner);
        $ownedTask = $this->postJson('/api/v1/tasks', [
            'title' => 'Owner task',
        ])->assertCreated()->json('data');
        $ownedTag = $this->postJson('/api/v1/tags', [
            'name' => 'Owner only',
        ])->assertCreated()->json('data');
        $ownedCategory = $this->postJson('/api/v1/categories', [
            'name' => 'Owner only',
            'type' => 'tasks',
        ])->assertCreated()->json('data');

        Sanctum::actingAs($otherUser);
        $this->getJson("/api/v1/tasks/{$ownedTask['uuid']}")->assertNotFound();
        $this->putJson("/api/v1/tasks/{$ownedTask['uuid']}", [
            'title' => 'Unauthorized update',
        ])->assertNotFound();
        $this->deleteJson("/api/v1/tasks/{$ownedTask['uuid']}")->assertNotFound();
        $this->postJson('/api/v1/tasks', [
            'title' => 'Cross-account category',
            'category_id' => $ownedCategory['uuid'],
        ])->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->postJson('/api/v1/tasks', [
            'title' => 'Cross-account tag',
            'tag_ids' => [$ownedTag['uuid']],
        ])->assertUnprocessable()->assertJsonValidationErrors('tag_uuids');
        $this->postJson('/api/v1/tasks', [
            'title' => 'Cross-account parent',
            'parent_task_id' => $ownedTask['uuid'],
        ])->assertUnprocessable()->assertJsonValidationErrors('parent_task_id');
    }

    public function test_invalid_priorities_dates_and_status_transitions_are_rejected(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/tasks', [
            'title' => 'Bad priority',
            'priority' => 'critical',
        ])->assertUnprocessable()->assertJsonValidationErrors('priority');
        $this->postJson('/api/v1/tasks', [
            'title' => 'Bad date range',
            'start_at' => '2026-12-15T10:00:00+06:30',
            'due_at' => '2026-12-14T10:00:00+06:30',
        ])->assertUnprocessable()->assertJsonValidationErrors('due_at');

        $cancelled = $this->postJson('/api/v1/tasks', [
            'title' => 'Cancelled work',
            'status' => 'cancelled',
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/tasks/{$cancelled['uuid']}/complete")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
        $this->postJson("/api/v1/tasks/{$cancelled['uuid']}/reopen")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }
}

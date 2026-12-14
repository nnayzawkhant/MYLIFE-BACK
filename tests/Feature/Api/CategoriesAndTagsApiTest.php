<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CategoriesAndTagsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/categories')->assertUnauthorized();
        $this->postJson('/api/v1/categories', [])->assertUnauthorized();
        $this->getJson('/api/v1/tags')->assertUnauthorized();
        $this->getJson('/api/v1/tag-assignments/task/'.Str::uuid())->assertUnauthorized();
    }

    public function test_categories_can_be_created_listed_filtered_and_updated(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $parent = $this->postJson('/api/v1/categories', [
            'name' => 'Work',
            'type' => 'tasks',
            'icon' => 'work',
            'color' => '#167D55',
            'description' => 'Work items',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Work')
            ->assertJsonPath('data.type', 'tasks')
            ->assertJsonPath('data.is_active', true)
            ->json('data');

        $child = $this->postJson('/api/v1/categories', [
            'name' => 'Planning',
            'type' => 'tasks',
            'parent_id' => $parent['uuid'],
        ])->assertCreated()
            ->assertJsonPath('data.parent_id', $parent['uuid'])
            ->json('data');

        $this->getJson('/api/v1/categories?type=tasks&search=plan&per_page=5')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $child['uuid'])
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('meta.summary.total', 2)
            ->assertJsonPath('meta.summary.active', 2);

        $categoryList = $this->getJson('/api/v1/categories?type=tasks&include_children=1')
            ->assertOk()
            ->json('data');
        $parentWithChildren = collect($categoryList)->first(
            fn (array $category): bool => $category['uuid'] === $parent['uuid'],
        );
        $this->assertSame($child['uuid'], $parentWithChildren['children'][0]['uuid']);

        $this->getJson('/api/v1/categories/'.$child['uuid'])
            ->assertOk()
            ->assertJsonPath('data.parent.uuid', $parent['uuid']);

        $this->putJson('/api/v1/categories/'.$child['uuid'], [
            'name' => '  Weekly   Planning ',
            'description' => 'Plan the next week',
            'color' => '#105C3F',
            'sort_order' => 3,
        ])->assertOk()
            ->assertJsonPath('data.name', 'Weekly Planning')
            ->assertJsonPath('data.description', 'Plan the next week')
            ->assertJsonPath('data.sort_order', 3);
    }

    public function test_category_validation_prevents_duplicates_invalid_types_and_bad_hierarchies(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $parent = $this->postJson('/api/v1/categories', [
            'name' => 'Monthly Budget',
            'type' => 'expenses',
        ])->assertCreated()->json('data');

        $this->postJson('/api/v1/categories', [
            'name' => ' monthly   budget ',
            'type' => 'expenses',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->postJson('/api/v1/categories', [
            'name' => 'Unmapped',
            'type' => 'unknown',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('type');

        $this->postJson('/api/v1/categories', [
            'name' => 'Invalid color',
            'type' => 'general',
            'color' => 'green',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('color');

        $child = $this->postJson('/api/v1/categories', [
            'name' => 'Bills',
            'type' => 'expenses',
            'parent_id' => $parent['uuid'],
        ])->assertCreated()->json('data');

        $this->putJson('/api/v1/categories/'.$parent['uuid'], [
            'parent_id' => $child['uuid'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('parent_id');

        $this->putJson('/api/v1/categories/'.$parent['uuid'], [
            'parent_id' => $parent['uuid'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('parent_id');

        $otherUser = User::factory()->create();
        $otherParent = $otherUser->categories()->create([
            'name' => 'Private parent',
            'normalized_name' => 'private parent',
            'type' => 'expenses',
        ]);
        $this->postJson('/api/v1/categories', [
            'name' => 'Cross-account child',
            'type' => 'expenses',
            'parent_id' => $otherParent->uuid,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('parent_id');
    }

    public function test_categories_prevent_unsafe_deletion_and_system_modification(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $parent = $user->categories()->create([
            'name' => 'Parent',
            'normalized_name' => 'parent',
            'type' => 'general',
        ]);
        $child = $user->categories()->create([
            'name' => 'Child',
            'normalized_name' => 'child',
            'type' => 'general',
            'parent_id' => $parent->id,
        ]);

        $this->deleteJson('/api/v1/categories/'.$parent->uuid)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('category');
        $this->patchJson('/api/v1/categories/'.$parent->uuid.'/status', [
            'is_active' => false,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');

        $this->patchJson('/api/v1/categories/'.$child->uuid.'/status', [
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('data.is_active', false);
        $this->patchJson('/api/v1/categories/'.$parent->uuid.'/status', [
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('data.is_active', false);
        $this->patchJson('/api/v1/categories/'.$child->uuid.'/status', [
            'is_active' => true,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');

        $this->deleteJson('/api/v1/categories/'.$child->uuid)
            ->assertOk()
            ->assertJsonPath('data.deleted', true);
        $this->deleteJson('/api/v1/categories/'.$parent->uuid)
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        $system = $user->categories()->create([
            'name' => 'System category',
            'normalized_name' => 'system category',
            'type' => 'general',
            'is_system' => true,
        ]);
        $this->putJson('/api/v1/categories/'.$system->uuid, [
            'name' => 'Changed',
        ])->assertForbidden();
        $this->deleteJson('/api/v1/categories/'.$system->uuid)->assertForbidden();
        $this->patchJson('/api/v1/categories/'.$system->uuid.'/status', [
            'is_active' => false,
        ])->assertForbidden();
    }

    public function test_categories_can_be_reordered_only_within_the_owned_type(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $first = $user->categories()->create([
            'name' => 'First',
            'normalized_name' => 'first',
            'type' => 'tasks',
            'sort_order' => 0,
        ]);
        $second = $user->categories()->create([
            'name' => 'Second',
            'normalized_name' => 'second',
            'type' => 'tasks',
            'sort_order' => 1,
        ]);

        $this->postJson('/api/v1/categories/reorder', [
            'type' => 'tasks',
            'items' => [
                ['uuid' => $first->uuid, 'sort_order' => 1],
                ['uuid' => $second->uuid, 'sort_order' => 0],
            ],
        ])->assertOk()
            ->assertJsonPath('data.reordered', true);
        $this->assertSame(1, $first->fresh()->sort_order);
        $this->assertSame(0, $second->fresh()->sort_order);

        $this->postJson('/api/v1/categories/reorder', [
            'type' => 'tasks',
            'items' => [
                ['uuid' => $first->uuid, 'sort_order' => 0],
                ['uuid' => (string) Str::uuid(), 'sort_order' => 1],
            ],
        ])->assertNotFound();
    }

    public function test_tags_support_crud_search_and_normalized_uniqueness(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $tag = $this->postJson('/api/v1/tags', [
            'name' => '  Important  ',
            'color' => '#B7E4C7',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Important')
            ->assertJsonPath('data.usage_count', 0)
            ->json('data');

        $this->postJson('/api/v1/tags', ['name' => ' important '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->getJson('/api/v1/tags?search=port&sort_by=name')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('meta.summary.total', 1);

        $this->getJson('/api/v1/tags/'.$tag['uuid'])
            ->assertOk()
            ->assertJsonPath('data.uuid', $tag['uuid']);
        $this->putJson('/api/v1/tags/'.$tag['uuid'], [
            'name' => 'Urgent',
            'color' => '#105C3F',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Urgent')
            ->assertJsonPath('data.color', '#105C3F');
        $this->deleteJson('/api/v1/tags/'.$tag['uuid'])
            ->assertOk()
            ->assertJsonPath('data.deleted', true);
        $this->getJson('/api/v1/tags/'.$tag['uuid'])->assertNotFound();
    }

    public function test_tag_assignment_is_owner_scoped_validated_and_repeat_safe(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $taskUuid = $this->createTask($user);
        $tagA = $user->tags()->create([
            'name' => 'Focus',
            'normalized_name' => 'focus',
            'color' => '#167D55',
        ]);
        $tagB = $user->tags()->create([
            'name' => 'Important',
            'normalized_name' => 'important',
        ]);

        $this->putJson('/api/v1/tag-assignments/task/'.$taskUuid, [
            'tag_uuids' => [$tagA->uuid, $tagB->uuid],
        ])->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.usage_count', 1);

        $this->putJson('/api/v1/tag-assignments/task/'.$taskUuid, [
            'tag_uuids' => [$tagA->uuid, $tagA->uuid],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('tag_uuids.1');

        $this->getJson('/api/v1/tag-assignments/task/'.$taskUuid)
            ->assertOk()
            ->assertJsonCount(2, 'data');
        $this->deleteJson('/api/v1/tag-assignments/task/'.$taskUuid.'/'.$tagB->uuid)
            ->assertOk()
            ->assertJsonPath('data.removed', true);
        $this->putJson('/api/v1/tag-assignments/task/'.$taskUuid, [
            'tag_uuids' => [],
        ])->assertOk()
            ->assertJsonCount(0, 'data');
        $this->assertDatabaseCount('taggables', 0);

        $this->getJson('/api/v1/tag-assignments/note/'.$taskUuid)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('record_type');

        $other = User::factory()->create();
        $otherTaskUuid = $this->createTask($other);
        Sanctum::actingAs($other);
        $this->getJson('/api/v1/tag-assignments/task/'.$taskUuid)->assertNotFound();
        $this->putJson('/api/v1/tag-assignments/task/'.$otherTaskUuid, [
            'tag_uuids' => [$tagA->uuid],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('tag_uuids');
    }

    public function test_category_and_tag_routes_do_not_expose_another_users_records(): void
    {
        $owner = User::factory()->create();
        $category = $owner->categories()->create([
            'name' => 'Private category',
            'normalized_name' => 'private category',
            'type' => 'general',
        ]);
        $tag = $owner->tags()->create([
            'name' => 'Private tag',
            'normalized_name' => 'private tag',
        ]);

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/categories/'.$category->uuid)->assertNotFound();
        $this->putJson('/api/v1/categories/'.$category->uuid, ['name' => 'Attempt'])->assertNotFound();
        $this->deleteJson('/api/v1/categories/'.$category->uuid)->assertNotFound();
        $this->getJson('/api/v1/tags/'.$tag->uuid)->assertNotFound();
        $this->putJson('/api/v1/tags/'.$tag->uuid, ['name' => 'Attempt'])->assertNotFound();
        $this->deleteJson('/api/v1/tags/'.$tag->uuid)->assertNotFound();
    }

    private function createTask(User $user): string
    {
        $uuid = (string) Str::uuid();
        $now = now();
        DB::table('tasks')->insert([
            'uuid' => $uuid,
            'user_id' => $user->id,
            'title' => 'Taggable task',
            'priority' => 'medium',
            'status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $uuid;
    }
}

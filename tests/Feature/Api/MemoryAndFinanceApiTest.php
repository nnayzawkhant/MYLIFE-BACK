<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MemoryAndFinanceApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_memories_are_owner_scoped_searchable_idempotent_and_keep_attachments_private(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($owner);

        $category = $this->postJson('/api/v1/categories', [
            'name' => 'Journal',
            'type' => 'notes',
        ])->assertCreated()->json('data');
        $tag = $this->postJson('/api/v1/tags', [
            'name' => 'Trip',
        ])->assertCreated()->json('data');
        $payload = [
            'client_uuid' => '4e114b2d-7266-4e8c-8e5e-2dff4e3a9a01',
            'title' => 'Mountain trip',
            'description' => 'Weekend memories',
            'memory_type' => 'photo',
            'category_uuid' => $category['uuid'],
            'tag_uuids' => [$tag['uuid']],
            'memory_date' => '2026-12-13T10:00:00+06:30',
        ];
        $memory = $this->postJson('/api/v1/memories', $payload)
            ->assertCreated()
            ->assertJsonPath('data.title', 'Mountain trip')
            ->assertJsonPath('data.category.name', 'Journal')
            ->assertJsonPath('data.tags.0.name', 'Trip')
            ->json('data');

        $this->postJson('/api/v1/memories', $payload)
            ->assertCreated()
            ->assertJsonPath('data.uuid', $memory['uuid']);
        $attachment = $this->post('/api/v1/memories/'.$memory['uuid'].'/attachments', [
            'client_uuid' => '0f16bf5a-51a0-4bfc-b90b-b1f90a2b04f0',
            'file' => UploadedFile::fake()->create('mountain.jpg', 10, 'image/jpeg'),
        ])->assertCreated()->json('data');

        $this->assertTrue(Storage::disk('local')->exists(
            'memories/'.$owner->id.'/memory/'.$memory['uuid'].'/0f16bf5a-51a0-4bfc-b90b-b1f90a2b04f0.jpg',
        ));
        $this->getJson('/api/v1/memories?search=mountain')
            ->assertOk()
            ->assertJsonPath('data.0.uuid', $memory['uuid']);

        Sanctum::actingAs($other);
        $this->getJson('/api/v1/memories/'.$memory['uuid'])->assertNotFound();
        $this->get('/api/v1/memory-attachments/'.$attachment['uuid'].'/download')->assertNotFound();
    }

    public function test_income_and_expense_transactions_update_real_summaries_and_preserve_wallet_history(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-13 18:00:00', 'Asia/Yangon'));
        $user = User::factory()->create();
        $user->preferences()->create([
            'language' => 'en',
            'theme' => 'light',
            'currency' => 'MMK',
            'timezone' => 'Asia/Yangon',
            'date_format' => 'yyyy-MM-dd',
        ]);
        Sanctum::actingAs($user);

        $wallet = $this->postJson('/api/v1/wallets', [
            'client_uuid' => 'b4a1bf88-1967-4956-b3ab-3ee9185c14b8',
            'name' => 'Cash',
            'currency' => 'MMK',
            'opening_balance' => 10000,
        ])->assertCreated()->json('data');
        $category = $this->postJson('/api/v1/categories', [
            'name' => 'Food',
            'type' => 'expenses',
        ])->assertCreated()->json('data');
        $transaction = $this->postJson('/api/v1/transactions', [
            'client_uuid' => 'f5231fc1-01b7-44af-9b96-9ff201857b49',
            'type' => 'expense',
            'amount' => 1500,
            'category' => 'Food',
            'category_uuid' => $category['uuid'],
            'wallet_uuid' => $wallet['uuid'],
            'occurred_at' => '2026-12-13T14:00:00+06:30',
        ])->assertCreated()->json('data');

        $this->getJson('/api/v1/transactions/summary')
            ->assertOk()
            ->assertJsonPath('data.currency', 'MMK')
            ->assertJsonPath('data.today.expenses', '1500.0000')
            ->assertJsonPath('data.today.balance', '-1500.0000')
            ->assertJsonPath('data.wallets.0.balance', '8500.0000');

        $this->putJson('/api/v1/transactions/'.$transaction['uuid'], [
            'amount' => 2000,
            'expected_updated_at' => $transaction['updated_at'],
        ])->assertOk()->assertJsonPath('data.amount', '2000.0000');

        $this->deleteJson('/api/v1/transactions/'.$transaction['uuid'])->assertOk();
        $this->deleteJson('/api/v1/wallets/'.$wallet['uuid'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('wallet');
        $this->getJson('/api/v1/transactions/summary')
            ->assertOk()
            ->assertJsonPath('data.today.expenses', '0.0000');
    }

    public function test_sync_changes_include_owned_tombstones_without_exposing_other_users_records(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($owner);
        $memory = $this->postJson('/api/v1/memories', [
            'client_uuid' => '8d91e875-156e-496f-9122-872240501e44',
            'title' => 'Delete later',
            'memory_type' => 'text',
        ])->assertCreated()->json('data');
        $this->deleteJson('/api/v1/memories/'.$memory['uuid'])->assertOk();

        Sanctum::actingAs($other);
        $response = $this->getJson('/api/v1/sync/changes?since=1970-01-01T00:00:00Z')
            ->assertOk();
        $this->assertCount(0, $response->json('data.memories'));

        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/sync/changes?since=1970-01-01T00:00:00Z')
            ->assertOk()
            ->assertJsonPath('data.memories.0.uuid', $memory['uuid'])
            ->assertJsonPath('data.memories.0.deleted_at', fn ($value) => $value !== null);
    }
}

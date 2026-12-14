<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfileApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_routes_require_authentication(): void
    {
        $this->getJson('/api/v1/profile')->assertUnauthorized();
    }

    public function test_user_can_get_and_update_only_their_own_profile(): void
    {
        $user = User::factory()->create(['name' => 'Original Name']);
        User::factory()->create(['name' => 'Other Account']);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/profile')
            ->assertOk()
            ->assertJsonPath('data.display_name', 'Original Name');

        $this->putJson('/api/v1/profile', [
            'first_name' => 'Test',
            'last_name' => 'User',
            'display_name' => 'Test User',
            'date_of_birth' => '1998-05-20',
            'gender' => 'prefer_not_to_say',
            'city' => 'Yangon',
            'country' => 'Myanmar',
            'timezone' => 'Asia/Yangon',
        ])
            ->assertOk()
            ->assertJsonPath('data.display_name', 'Test User')
            ->assertJsonPath('data.first_name', 'Test');

        $this->assertSame('Test User', $user->fresh()->name);
        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'first_name' => 'Test',
        ]);
    }

    public function test_profile_rejects_protected_fields_and_invalid_values(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->putJson('/api/v1/profile', [
            'user_id' => 999,
            'status' => 'admin',
        ])->assertUnprocessable();

        $this->putJson('/api/v1/profile', [
            'date_of_birth' => 'not-a-date',
            'gender' => 'unknown',
        ])->assertUnprocessable();
    }

    public function test_account_endpoint_returns_safe_account_information(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/profile/account')
            ->assertOk()
            ->assertJsonPath('data.id', $user->uuid)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.email_verified', true)
            ->assertJsonMissingPath('data.password');
    }

    public function test_profile_photo_upload_download_and_removal_are_private(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $firstUpload = $this->postJson('/api/v1/profile/photo', [
            'photo' => $this->fakePng(),
        ])
            ->assertOk()
            ->assertJsonPath('data.avatar_url', '/api/v1/profile/photo');

        $firstPath = $user->profile()->firstOrFail()->avatar_path;
        $firstVersion = $firstUpload->json('data.avatar_version');
        $this->assertNotEmpty($firstVersion);
        $secondUpload = $this->postJson('/api/v1/profile/photo', [
            'photo' => $this->fakePng(),
        ])
            ->assertOk()
            ->assertJsonPath('data.avatar_url', '/api/v1/profile/photo');
        $this->assertNotSame($firstVersion, $secondUpload->json('data.avatar_version'));

        $path = $user->profile()->firstOrFail()->avatar_path;
        Storage::disk('local')->assertMissing($firstPath);
        Storage::disk('local')->assertExists($path);
        $this->get('/api/v1/profile/photo')->assertOk();

        $this->deleteJson('/api/v1/profile/photo')
            ->assertOk()
            ->assertJsonPath('data.avatar_url', null)
            ->assertJsonPath('data.avatar_version', null);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_profile_photo_rejects_non_images_and_oversized_files(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/profile/photo', [
            'photo' => UploadedFile::fake()->create('document.pdf', 20, 'application/pdf'),
        ])->assertUnprocessable();

        $this->postJson('/api/v1/profile/photo', [
            'photo' => $this->fakePng(5 * 1024 * 1024 + 1),
        ])->assertUnprocessable();
    }

    public function test_password_change_checks_current_password_and_revokes_other_tokens(): void
    {
        $user = User::factory()->create(['password' => 'OldPassword123']);
        $currentToken = $user->createToken('current');
        $user->createToken('other-device');
        $this->withToken($currentToken->plainTextToken);

        $this->putJson('/api/v1/profile/password', [
            'current_password' => 'incorrect',
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ])->assertUnprocessable();

        $this->putJson('/api/v1/auth/change-password', [
            'current_password' => 'OldPassword123',
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewPassword123', $user->fresh()->password));
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $currentToken->accessToken->id]);
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'other-device',
        ]);
    }

    public function test_preferences_return_defaults_and_support_partial_updates(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/preferences')
            ->assertOk()
            ->assertJsonPath('data.language', 'my')
            ->assertJsonPath('data.currency', 'MMK')
            ->assertJsonPath('data.notification_enabled', true);

        $this->putJson('/api/v1/preferences', ['theme' => 'dark'])
            ->assertOk()
            ->assertJsonPath('data.theme', 'dark')
            ->assertJsonPath('data.language', 'my');
    }

    private function fakePng(int $extraBytes = 0): UploadedFile
    {
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l2cAAAAASUVORK5CYII=',
            true,
        );
        $this->assertNotFalse($png);

        return UploadedFile::fake()->createWithContent(
            'avatar.png',
            $png.str_repeat('x', $extraBytes),
        );
    }
}

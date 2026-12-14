<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['user', 'token']]);

        $this->assertDatabaseHas('users', ['email' => 'test@example.com']);
    }

    public function test_user_can_login_and_load_profile(): void
    {
        $user = User::factory()->create([
            'email' => 'login@example.com',
            'password' => 'Password123',
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'login' => 'login@example.com',
            'password' => 'Password123',
        ]);

        $login->assertOk()->assertJsonPath('success', true);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'login@example.com');
    }

    public function test_invalid_login_returns_a_validation_error(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'login' => 'unknown@example.com',
            'password' => 'wrong-password',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.login.0', 'The provided credentials are incorrect.');
    }

    public function test_authenticated_user_can_update_preferences(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/preferences', [
            'language' => 'en',
            'theme' => 'dark',
            'currency' => 'MMK',
            'timezone' => 'Asia/Yangon',
        ])
            ->assertOk()
            ->assertJsonPath('data.language', 'en')
            ->assertJsonPath('data.currency', 'MMK');
    }
}

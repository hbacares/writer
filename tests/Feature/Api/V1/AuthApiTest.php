<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_returns_a_token_and_the_token_authenticates_requests(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass-123']);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'secret-pass-123',
            'device_name' => 'iPhone',
        ]);

        $response->assertOk()->assertJsonPath('user.email', $user->email);

        $this->withToken($response->json('token'))
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    public function test_login_fails_with_a_wrong_password(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'wrong',
            'device_name' => 'iPhone',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_protected_routes_require_a_token(): void
    {
        $this->getJson('/api/v1/stories')->assertUnauthorized();
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $first = $user->createToken('phone')->plainTextToken;
        $user->createToken('mac');

        $this->withToken($first)->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_user_can_update_profile_and_password(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass-123']);
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/me', ['name' => 'New Name', 'email' => 'new@example.com'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New Name');

        $this->putJson('/api/v1/me/password', [
            'current_password' => 'secret-pass-123',
            'password' => 'another-pass-456',
            'password_confirmation' => 'another-pass-456',
        ])->assertNoContent();
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create(['password' => 'secret-pass-123']);
        Sanctum::actingAs($user);

        $this->deleteJson('/api/v1/me', ['password' => 'secret-pass-123'])->assertNoContent();

        $this->assertModelMissing($user);
    }
}

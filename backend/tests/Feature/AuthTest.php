<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const ACCOUNT = [
        'name' => 'Demo',
        'email' => 'demo@example.test',
        'password' => 'password',
        'password_confirmation' => 'password',
    ];

    public function test_registration_returns_a_usable_token(): void
    {
        $token = $this->postJson('/api/auth/register', self::ACCOUNT)
            ->assertCreated()->assertJsonMissingPath('data.password')->json('token');

        $this->assertTrue(Hash::check('password', User::sole()->password));
        $this->withToken($token)->getJson('/api/auth/me')
            ->assertOk()->assertJsonPath('data.email', self::ACCOUNT['email']);
    }

    public function test_registration_rejects_privileged_fields_and_invalid_confirmation(): void
    {
        $this->postJson('/api/auth/register', [
            ...self::ACCOUNT,
            'role' => 'admin',
            'company_id' => 1,
            'password_confirmation' => 'different',
        ])->assertUnprocessable()->assertJsonValidationErrors(['role', 'company_id', 'password']);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_duplicate_email_is_rejected(): void
    {
        User::factory()->create(['email' => self::ACCOUNT['email']]);
        $this->postJson('/api/auth/register', self::ACCOUNT)->assertJsonValidationErrors('email');
    }

    public function test_wrong_password_does_not_issue_a_token(): void
    {
        $user = User::factory()->create();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertUnauthorized()->assertJsonMissingPath('token');
    }

    public function test_guests_cannot_access_private_routes(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
        $this->postJson('/api/auth/logout')->assertUnauthorized();
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $other = $user->createToken('mobile');
        $token = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->json('token');

        $this->withToken($token)->postJson('/api/auth/logout')->assertNoContent();
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertModelExists($other->accessToken);
    }
}

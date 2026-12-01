<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function registrationData(): array
    {
        return [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ];
    }

    public function test_user_can_register(): void
    {
        $this->postJson('/api/register', $this->registrationData())
            ->assertCreated()
            ->assertJsonStructure(['data', 'token'])
            ->assertJsonPath('data.coins', 0);

        $this->assertDatabaseHas('users', [
            'email' => 'test@example.com',
            'coins' => 0,
        ]);
    }

    public function test_registration_cannot_assign_coins(): void
    {
        $data = $this->registrationData();
        $data['coins'] = 999999;

        $this->postJson('/api/register', $data)
            ->assertCreated();

        $this->assertDatabaseHas('users', [
            'email' => 'test@example.com',
            'coins' => 0,
        ]);
    }

    public function test_password_is_stored_as_hash(): void
    {
        $this->postJson('/api/register', $this->registrationData())
            ->assertCreated();

        $user = User::where('email', 'test@example.com')
            ->firstOrFail();

        $this->assertNotEquals('Password123!', $user->password);

        $this->assertTrue(
            Hash::check('Password123!', $user->password)
        );
    }

    public function test_duplicate_email_cannot_register(): void
    {
        $data = $this->registrationData();

        $this->postJson('/api/register', $data)
            ->assertCreated();

        $this->postJson('/api/register', $data)
            ->assertUnprocessable();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_invalid_registration_returns_validation_error(): void
    {
        $this->postJson('/api/register', [
            'email' => 'invalid-email',
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['errors']);
    }

    public function test_user_can_login(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('Password123!'),
        ]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'Password123!',
        ])->assertOk()
            ->assertJsonStructure(['data', 'token']);
    }

    public function test_invalid_credentials_return_401(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('Password123!'),
        ]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'incorrect',
        ])->assertUnauthorized()
            ->assertJsonPath('code', 'INVALID_CREDENTIALS');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_user_can_access_profile_with_token(): void
    {
        $user = User::factory()->create();

        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);
    }

    public function test_logout_revokes_token(): void
    {
        $user = User::factory()->create();

        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertUnauthorized();
    }

    public function test_invalid_token_cannot_access_profile(): void
    {
        $this->withToken('invalid-token')
            ->getJson('/api/user')
            ->assertUnauthorized();
    }

    public function test_unauthenticated_response_has_expected_format(): void
    {
        $this->getJson('/api/user')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED')
            ->assertJsonStructure(['code', 'error']);
    }

    public function test_login_is_rate_limited(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'incorrect',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'incorrect',
        ])->assertStatus(429);
    }
}

<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_always_creates_a_customer_and_returns_a_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'first_name' => 'Taylor',
            'middle_name' => '',
            'last_name' => 'Visitor',
            'suffix' => '',
            'email' => 'TAYLOR@gmail.com',
            'phone' => '09171234567',
            'password' => 'Wave@1234!',
            'password_confirmation' => 'Wave@1234!',
            'role' => 'admin',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'taylor@gmail.com')
            ->assertJsonPath('data.user.full_name', 'Taylor Visitor')
            ->assertJsonPath('data.user.role', 'customer')
            ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'name', 'full_name', 'first_name', 'middle_name', 'last_name', 'suffix', 'email', 'phone', 'role']]]);

        $user = User::query()->where('email', 'taylor@gmail.com')->firstOrFail();
        $this->assertSame(Role::Customer, $user->role);
        $this->assertTrue(Hash::check('Wave@1234!', $user->password));
    }

    public function test_login_me_and_logout_use_and_revoke_the_bearer_token(): void
    {
        User::query()->create([
            'name' => 'Morgan Visitor',
            'email' => 'morgan@example.test',
            'password' => 'safe-password',
            'role' => Role::Customer,
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'MORGAN@example.test',
            'password' => 'safe-password',
        ])->assertOk()
            ->assertJsonPath('success', true);

        $token = $login->json('data.token');

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.email', 'morgan@example.test');

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => explode('|', $token, 2)[0],
        ]);
        Auth::forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }

    public function test_invalid_credentials_return_the_standard_error_envelope(): void
    {
        $this->postJson('/api/v1/auth/login', [
            'email' => 'missing@example.test',
            'password' => 'incorrect',
        ])->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('data', null)
            ->assertJsonStructure(['success', 'message', 'data', 'errors']);
    }

    public function test_registration_validation_uses_the_standard_error_envelope(): void
    {
        $this->postJson('/api/v1/auth/register', [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('data', null)
            ->assertJsonStructure(['success', 'message', 'data', 'errors' => ['first_name', 'email', 'password']]);
    }

    public function test_role_middleware_allows_only_the_configured_roles(): void
    {
        Route::middleware(['auth:sanctum', 'role:admin'])
            ->get('/api/v1/testing/admin-only', fn () => response()->json(['success' => true]));

        $customer = $this->createUser('customer@example.test', Role::Customer);
        $customerToken = $customer->createToken('test')->plainTextToken;
        $this->withToken($customerToken)
            ->getJson('/api/v1/testing/admin-only')
            ->assertForbidden()
            ->assertJsonPath('success', false);

        Auth::forgetGuards();

        $admin = $this->createUser('admin@example.test', Role::Admin);
        $adminToken = $admin->createToken('test')->plainTextToken;
        $this->withToken($adminToken)
            ->getJson('/api/v1/testing/admin-only')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    private function createUser(string $email, Role $role): User
    {
        return User::query()->create([
            'name' => 'Test User',
            'email' => $email,
            'password' => 'safe-password',
            'role' => $role,
        ]);
    }
}

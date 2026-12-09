<?php

namespace Tests\Feature;

use App\Models\User;
use App\Rules\PersonName;
use App\Rules\PhilippineMobileNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class RegistrationRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_rejects_weak_passwords_and_identity_text(): void
    {
        foreach ([
            'Demo@1!',
            'lowercase1!',
            'UPPERCASE1!',
            'NoNumber@!',
            'NoSpecial123',
            'Has space1!',
            'Taylor@123A',
            'Visitor@123A',
        ] as $password) {
            $this->postJson('/api/v1/auth/register', $this->registrationPayload($password))
                ->assertUnprocessable()
                ->assertJsonStructure(['errors' => ['password']]);
        }
    }

    public function test_registration_rejects_mismatched_confirmation_and_invalid_phone(): void
    {
        $this->postJson('/api/v1/auth/register', [
            ...$this->registrationPayload('Wave@1234!'),
            'password_confirmation' => 'Different@1234!',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.password_confirmation.0', 'Passwords do not match.');

        $this->postJson('/api/v1/auth/register', [
            ...$this->registrationPayload('Wave@1234!'),
            'phone' => '12345',
            'email' => 'another.person@gmail.com',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.phone.0', 'Enter a Philippine mobile number, such as 09171234567 or +639171234567.');
    }

    public function test_registration_rejects_invalid_and_duplicate_emails(): void
    {
        $this->postJson('/api/v1/auth/register', [
            ...$this->registrationPayload('Wave@1234!'),
            'email' => 'not-an-email',
        ])->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['email']]);

        $this->postJson('/api/v1/auth/register', [
            ...$this->registrationPayload('Wave@1234!'),
            'email' => 'taylor@not-a-real-domain.invalid',
        ])->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['email']]);

        User::query()->create([
            'first_name' => 'Existing',
            'last_name' => 'Customer',
            'email' => 'taylor@gmail.com',
            'password' => 'existing-demo-password',
        ]);

        $this->postJson('/api/v1/auth/register', $this->registrationPayload('Wave@1234!'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'An account already uses this email address.');
    }

    public function test_person_name_and_phone_rules_reject_digits_and_wrong_mobile_formats(): void
    {
        $this->assertFalse(Validator::make(['name' => 'Maria2'], ['name' => [new PersonName]])->passes());
        $this->assertFalse(Validator::make(['phone' => '08171234567'], ['phone' => [new PhilippineMobileNumber]])->passes());
        $this->assertTrue(Validator::make(['name' => 'Maria Dela-Cruz'], ['name' => [new PersonName]])->passes());
        $this->assertTrue(Validator::make(['phone' => '+639171234567'], ['phone' => [new PhilippineMobileNumber]])->passes());
    }

    public function test_legacy_name_updates_keep_the_structured_full_name_in_sync(): void
    {
        $user = User::query()->create([
            'name' => 'Maria Cruz Santos Jr.',
            'email' => 'maria@example.test',
            'password' => 'existing-demo-password',
        ]);

        $this->assertSame('Maria Cruz Santos Jr.', $user->full_name);
        $this->assertSame('Cruz', $user->middle_name);
        $this->assertSame('Jr.', $user->suffix);

        $user->update(['name' => 'Lea Marie Reyes']);

        $this->assertSame('Lea Marie Reyes', $user->fresh()->full_name);
        $this->assertSame('Marie', $user->fresh()->middle_name);
    }

    private function registrationPayload(string $password): array
    {
        return [
            'first_name' => 'Taylor',
            'middle_name' => '',
            'last_name' => 'Visitor',
            'suffix' => '',
            'email' => 'taylor@gmail.com',
            'phone' => '09171234567',
            'password' => $password,
            'password_confirmation' => $password,
        ];
    }
}

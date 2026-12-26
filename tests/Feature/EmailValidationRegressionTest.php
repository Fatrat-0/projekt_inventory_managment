<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class EmailValidationRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_forms_reject_manipulated_email_without_client_validation(): void
    {
        foreach (['nincskukac', 'nev@@pelda.hu'] as $email) {
            $this->postJson('/login', ['email' => $email, 'password' => 'private-test-password'])->assertUnprocessable()->assertJsonValidationErrors('email');
            $this->postJson('/forgot-password', ['email' => $email])->assertUnprocessable()->assertJsonValidationErrors('email');
            $this->assertGuest();
        }
    }

    public function test_manipulated_user_creation_email_cannot_create_an_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->postJson('/users', ['name' => 'Teszt', 'email' => 'nincskukac', 'role' => 'worker', 'password_delivery' => 'temporary'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame(1, User::count());
    }

    public function test_manipulated_profile_email_cannot_change_existing_account_data(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->patchJson('/profile', ['name' => $user->name, 'email' => 'nincskukac'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame($user->email, $user->fresh()->email);
    }
}

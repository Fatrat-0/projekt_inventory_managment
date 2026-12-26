<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile/jelszo')
            ->put('/password', [
                'current_password' => 'password',
                'password' => 'new-long-password',
                'password_confirmation' => 'new-long-password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile/jelszo');

        $this->assertTrue(Hash::check('new-long-password', $user->refresh()->password));
    }

    public function test_correct_password_must_be_provided_to_update_password(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile/jelszo')
            ->put('/password', [
                'current_password' => 'wrong-password',
                'password' => 'new-long-password',
                'password_confirmation' => 'new-long-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('updatePassword', 'current_password')
            ->assertRedirect('/profile/jelszo');
    }
}

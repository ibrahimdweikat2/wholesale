<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_can_be_confirmed()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/auth/user/confirmed-password-status')->assertOk()->assertJsonPath('confirmed', false);
        $this->actingAs($user)->postJson('/api/auth/user/confirm-password', ['password' => 'password'])->assertCreated();
        $this->actingAs($user)->getJson('/api/auth/user/confirmed-password-status')->assertOk()->assertJsonPath('confirmed', true);
    }

    public function test_a_wrong_password_is_not_confirmed()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/auth/user/confirm-password', ['password' => 'wrong'])->assertUnprocessable();
    }

    public function test_password_confirmation_requires_authentication()
    {
        $this->postJson('/api/auth/user/confirm-password', ['password' => 'password'])->assertUnauthorized();
    }
}

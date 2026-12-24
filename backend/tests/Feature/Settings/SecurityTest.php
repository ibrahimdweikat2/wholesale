<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_screen_requires_a_recent_password_confirmation()
    {
        $user = User::factory()->create();

        // 423 tells the React app to show the confirm-password screen first.
        $this->actingAs($user)->getJson('/api/settings/security')->assertStatus(423);
    }

    public function test_security_screen_loads_after_password_confirmation()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->getJson('/api/settings/security')
            ->assertOk()
            ->assertJsonStructure(['passwordRules']);
    }

    public function test_password_can_be_updated()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->putJson('/api/settings/password', [
                'current_password' => 'password',
                'password' => 'New-Pass-2026',
                'password_confirmation' => 'New-Pass-2026',
            ])
            ->assertOk()
            ->assertJsonPath('toast.message', 'Password updated.');

        $this->assertTrue(Hash::check('New-Pass-2026', $user->refresh()->password));
    }

    public function test_correct_password_must_be_provided_to_update_password()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->putJson('/api/settings/password', [
                'current_password' => 'wrong-password',
                'password' => 'New-Pass-2026',
                'password_confirmation' => 'New-Pass-2026',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');
    }
}

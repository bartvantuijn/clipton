<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_installation_closes_after_the_first_account(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/settings')->assertRedirect('/login');
        $this->get('/login')->assertSee('Create account');
        $account = [
            'name' => 'Taylor',
            'email' => 'owner@example.test',
            'password' => 'sample-password',
            'password_confirmation' => 'sample-password',
            'timezone' => 'Europe/Amsterdam',
        ];
        $this->post('/setup', ['timezone' => 'Unknown'] + $account)->assertSessionHasErrors('timezone');
        $this->post('/setup', $account)->assertRedirect('/');
        $this->get('/')->assertOk()->assertSee('Welcome, Taylor');
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/login')->assertDontSee('Create account');
        $this->post('/setup', $account)->assertForbidden();
        $this->assertDatabaseCount('users', 1);
        $this->post('/login', ['password' => 'incorrect'] + $account)->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', $account)->assertRedirect('/');
        $this->assertAuthenticatedAs(User::first());
    }

    public function test_owner_can_update_preferences_only(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/settings')->assertOk();
        $this->put('/settings', ['name' => 'Sam', 'timezone' => 'UTC', 'email' => 'new@example.test'])->assertSessionHas('status');
        $this->assertDatabaseHas('users', ['name' => 'Sam', 'timezone' => 'UTC', 'email' => $user->email]);
    }
}

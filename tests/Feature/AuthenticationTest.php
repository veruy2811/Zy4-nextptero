<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_register_and_is_logged_in(): void
    {
        $response = $this->post('http://panel.zy4.test/register', [
            'name' => 'Customer One',
            'email' => 'customer@example.test',
            'password' => 'secure-password-123',
            'password_confirmation' => 'secure-password-123',
        ]);

        $response->assertRedirect(route('panel.dashboard'));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'customer@example.test', 'is_admin' => false]);
    }

    public function test_customer_can_login_and_logout(): void
    {
        $user = User::create([
            'name' => 'Customer Two',
            'email' => 'customer2@example.test',
            'password' => 'secure-password-123',
        ]);

        $this->post('http://panel.zy4.test/login', [
            'email' => $user->email,
            'password' => 'secure-password-123',
        ])->assertRedirect(route('panel.dashboard'));

        $this->assertAuthenticatedAs($user);

        $this->post('http://panel.zy4.test/logout')->assertRedirect(route('panel.login'));
        $this->assertGuest();
    }

    public function test_guest_is_redirected_to_login_before_opening_dashboard(): void
    {
        $this->get('http://panel.zy4.test/dashboard')
            ->assertRedirect(route('panel.login'));
    }
}

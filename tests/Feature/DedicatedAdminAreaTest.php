<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DedicatedAdminAreaTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_dedicated_admin_dashboard_on_account_domain(): void
    {
        $admin = User::create([
            'name' => 'Store Admin',
            'email' => 'admin@example.test',
            'password' => 'secure-password-123',
        ]);
        $admin->forceFill(['is_admin' => true, 'email_verified_at' => now()])->save();

        $this->actingAs($admin)
            ->get('http://account.zy4.test/admin')
            ->assertOk()
            ->assertSee('ZY4 CONTROL CENTER')
            ->assertSee('Admin overview')
            ->assertSee('Pelanggan')
            ->assertSee('Pterodactyl');
    }

    public function test_customer_cannot_open_dedicated_admin_dashboard(): void
    {
        $customer = User::create([
            'name' => 'Regular Customer',
            'email' => 'customer@example.test',
            'password' => 'secure-password-123',
        ]);
        $customer->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($customer)
            ->get('http://account.zy4.test/admin')
            ->assertForbidden();
    }

    public function test_customer_dashboard_has_sidebar_without_admin_management_links(): void
    {
        $customer = User::create([
            'name' => 'Regular Customer',
            'email' => 'customer@example.test',
            'password' => 'secure-password-123',
        ]);
        $customer->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($customer)
            ->get('http://account.zy4.test/dashboard')
            ->assertOk()
            ->assertSee('zy4-customer-sidebar')
            ->assertSee('Server saya')
            ->assertSee('Wallet')
            ->assertDontSee('ZY4 CONTROL CENTER')
            ->assertDontSee('Kelola pelanggan')
            ->assertDontSee('Integrasi Pterodactyl');
    }
}

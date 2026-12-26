<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::create([
            'name' => 'Store Admin',
            'email' => 'store-admin@example.test',
            'password' => 'password',
        ]);
        $admin->forceFill(['is_admin' => true, 'email_verified_at' => now()])->save();

        return $admin;
    }

    private function customer(): User
    {
        $customer = User::create([
            'name' => 'Store Customer',
            'email' => 'store-customer@example.test',
            'password' => 'password',
        ]);
        $customer->forceFill(['email_verified_at' => now()])->save();
        app(WalletService::class)->credit($customer, 20000, 'admin-user-fixture', 'Fixture funding');

        return $customer;
    }

    public function test_admin_can_credit_customer_wallet_and_it_is_ledgered(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();

        $this->actingAs($admin)
            ->post('http://account.zy4.test/admin/users/'.$customer->id.'/wallet', [
                'direction' => 'credit',
                'amount' => 5000,
                'reason' => 'Promosi pelanggan',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('wallets', ['user_id' => $customer->id, 'balance' => 25000]);
        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $customer->wallet()->value('id'),
            'type' => 'credit',
            'amount' => 5000,
            'description' => 'Promosi pelanggan',
        ]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'admin.wallet.adjusted']);
    }

    public function test_admin_cannot_debit_more_than_customer_balance(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();

        $this->actingAs($admin)
            ->post('http://account.zy4.test/admin/users/'.$customer->id.'/wallet', [
                'direction' => 'debit',
                'amount' => 30000,
                'reason' => 'Koreksi saldo',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors();

        $this->assertDatabaseHas('wallets', ['user_id' => $customer->id, 'balance' => 20000]);
    }

    public function test_non_admin_cannot_open_customer_management(): void
    {
        $customer = $this->customer();

        $this->actingAs($customer)
            ->get('http://account.zy4.test/admin/users')
            ->assertForbidden();
    }
}

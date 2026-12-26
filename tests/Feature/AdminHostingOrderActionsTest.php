<?php

namespace Tests\Feature;

use App\Models\HostingOrder;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminHostingOrderActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_suspend_customer_server_and_audit_action(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'order-admin@example.test', 'password' => 'password']);
        $admin->forceFill(['is_admin' => true, 'email_verified_at' => now()])->save();
        $customer = User::create(['name' => 'Customer', 'email' => 'order-customer@example.test', 'password' => 'password']);
        $customer->forceFill(['email_verified_at' => now()])->save();

        $product = Product::create([
            'name' => 'Order Package',
            'slug' => 'order-package',
            'price' => 10000,
            'billing_period' => 'monthly',
            'ram_mb' => 1024,
            'disk_mb' => 1024,
            'cpu_percent' => 100,
            'io_weight' => 500,
            'backup_limit' => 0,
            'database_limit' => 0,
            'allocation_limit' => 1,
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $order = HostingOrder::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $customer->id,
            'product_id' => $product->id,
            'server_name' => 'Admin Controlled Server',
            'amount' => 10000,
            'billing_period' => 'monthly',
            'status' => 'active',
            'pterodactyl_server_id' => 700,
            'server_identifier' => 'srv700',
            'expires_at' => now()->addMonth(),
        ]);
        Setting::put('pterodactyl_url', 'https://panel.example.test');
        Setting::put('pterodactyl_api_key', Crypt::encryptString('ptla_'.str_repeat('h', 40)));
        Http::fake([
            'panel.example.test/api/application/servers/700/suspend' => Http::response([], 204),
        ]);

        $this->actingAs($admin)
            ->post('http://account.zy4.test/admin/orders/'.$order->id.'/suspend')
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame('suspended', $order->fresh()->status);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'hosting_order.admin_suspended']);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $customer->id,
            'type' => \App\Notifications\AccountActivityNotification::class,
        ]);
    }
}

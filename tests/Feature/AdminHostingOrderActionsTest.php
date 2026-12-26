<?php

namespace Tests\Feature;

use App\Models\HostingOrder;
use App\Models\Product;
use App\Models\PterodactylAllocation;
use App\Models\PterodactylNode;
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

    public function test_admin_can_manually_assign_available_allocation_to_queued_order(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'manual-admin@example.test', 'password' => 'password']);
        $admin->forceFill(['is_admin' => true, 'email_verified_at' => now()])->save();
        $customer = User::create(['name' => 'Customer', 'email' => 'manual-customer@example.test', 'password' => 'password']);
        $customer->forceFill(['email_verified_at' => now()])->save();
        $product = Product::create([
            'name' => 'Queued Package',
            'slug' => 'queued-package',
            'price' => 10000,
            'billing_period' => 'monthly',
            'ram_mb' => 1024,
            'disk_mb' => 1024,
            'cpu_percent' => 100,
            'io_weight' => 500,
            'backup_limit' => 0,
            'database_limit' => 0,
            'allocation_limit' => 1,
            'allowed_node_ids' => [10],
            'is_active' => true,
            'sort_order' => 1,
        ]);
        PterodactylNode::create([
            'pterodactyl_id' => 10,
            'name' => 'Allowed Manual Node',
            'fqdn' => 'node10.example.test',
            'is_available' => true,
            'maintenance_mode' => false,
        ]);
        PterodactylAllocation::create([
            'pterodactyl_id' => 320,
            'node_pterodactyl_id' => 10,
            'ip' => '192.0.2.10',
            'port' => 25565,
            'is_assigned' => false,
            'is_available' => true,
        ]);
        $order = HostingOrder::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $customer->id,
            'product_id' => $product->id,
            'server_name' => 'Manual Assignment Server',
            'amount' => 10000,
            'billing_period' => 'monthly',
            'status' => 'queued',
        ]);

        $this->actingAs($admin)
            ->post('http://account.zy4.test/admin/orders/'.$order->id.'/allocation', [
                'allocation_id' => 320,
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame('queued', $order->fresh()->status);
        $this->assertSame(320, $order->fresh()->allocation_id);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'hosting_order.allocation_manually_assigned',
        ]);
        $audit = \App\Models\AdminAuditLog::query()
            ->where('action', 'hosting_order.allocation_manually_assigned')
            ->latest('id')
            ->first();
        $this->assertFalse((bool) data_get($audit?->metadata, 'outside_product_allowlist'));
    }

    public function test_admin_cannot_assign_allocation_outside_product_node_allowlist(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'allowlist-admin@example.test', 'password' => 'password']);
        $admin->forceFill(['is_admin' => true, 'email_verified_at' => now()])->save();
        $customer = User::create(['name' => 'Customer', 'email' => 'allowlist-customer@example.test', 'password' => 'password']);
        $customer->forceFill(['email_verified_at' => now()])->save();
        $product = Product::create([
            'name' => 'Restricted Package',
            'slug' => 'restricted-package',
            'price' => 10000,
            'billing_period' => 'monthly',
            'ram_mb' => 1024,
            'disk_mb' => 1024,
            'cpu_percent' => 100,
            'io_weight' => 500,
            'backup_limit' => 0,
            'database_limit' => 0,
            'allocation_limit' => 1,
            'allowed_node_ids' => [10],
            'is_active' => true,
            'sort_order' => 1,
        ]);
        PterodactylNode::create([
            'pterodactyl_id' => 20,
            'name' => 'Disallowed Node',
            'fqdn' => 'node20.example.test',
            'is_available' => true,
            'maintenance_mode' => false,
        ]);
        PterodactylAllocation::create([
            'pterodactyl_id' => 320,
            'node_pterodactyl_id' => 20,
            'ip' => '192.0.2.20',
            'port' => 25565,
            'is_assigned' => false,
            'is_available' => true,
        ]);
        $order = HostingOrder::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $customer->id,
            'product_id' => $product->id,
            'server_name' => 'Restricted Server',
            'amount' => 10000,
            'billing_period' => 'monthly',
            'status' => 'queued',
        ]);

        $this->actingAs($admin)
            ->post('http://account.zy4.test/admin/orders/'.$order->id.'/allocation', [
                'allocation_id' => 320,
            ])
            ->assertUnprocessable();

        $this->assertNull($order->fresh()->allocation_id);
    }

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

    public function test_admin_allocation_choices_are_sorted_by_node_priority(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'priority-admin@example.test', 'password' => 'password']);
        $admin->forceFill(['is_admin' => true, 'email_verified_at' => now()])->save();
        $customer = User::create(['name' => 'Customer', 'email' => 'priority-customer@example.test', 'password' => 'password']);
        $customer->forceFill(['email_verified_at' => now()])->save();
        $product = Product::create([
            'name' => 'Priority Package',
            'slug' => 'priority-package',
            'price' => 10000,
            'billing_period' => 'monthly',
            'ram_mb' => 1024,
            'disk_mb' => 1024,
            'cpu_percent' => 100,
            'io_weight' => 500,
            'backup_limit' => 0,
            'database_limit' => 0,
            'allocation_limit' => 1,
            'allowed_node_ids' => [10, 20],
            'is_active' => true,
            'sort_order' => 1,
        ]);
        PterodactylNode::create([
            'pterodactyl_id' => 10,
            'name' => 'Low Priority Node',
            'fqdn' => 'low.example.test',
            'priority' => 100,
            'is_available' => true,
            'maintenance_mode' => false,
        ]);
        PterodactylNode::create([
            'pterodactyl_id' => 20,
            'name' => 'High Priority Node',
            'fqdn' => 'high.example.test',
            'priority' => 900,
            'is_available' => true,
            'maintenance_mode' => false,
        ]);
        PterodactylAllocation::create([
            'pterodactyl_id' => 320,
            'node_pterodactyl_id' => 10,
            'ip' => '192.0.2.10',
            'port' => 25565,
            'is_assigned' => false,
            'is_available' => true,
        ]);
        PterodactylAllocation::create([
            'pterodactyl_id' => 420,
            'node_pterodactyl_id' => 20,
            'ip' => '192.0.2.20',
            'port' => 25566,
            'is_assigned' => false,
            'is_available' => true,
        ]);
        $order = HostingOrder::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $customer->id,
            'product_id' => $product->id,
            'server_name' => 'Priority Selection Server',
            'amount' => 10000,
            'billing_period' => 'monthly',
            'status' => 'queued',
        ]);

        $this->actingAs($admin)
            ->get('http://account.zy4.test/admin/orders/'.$order->id)
            ->assertOk()
            ->assertSeeInOrder([
                'High Priority Node — 192.0.2.20:25566',
                'Low Priority Node — 192.0.2.10:25565',
            ]);
    }

}

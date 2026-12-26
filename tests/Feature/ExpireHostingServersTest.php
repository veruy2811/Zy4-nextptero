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

class ExpireHostingServersTest extends TestCase
{
    use RefreshDatabase;

    public function test_expiry_command_suspends_only_active_orders_past_expiry(): void
    {
        $user = User::create([
            'name' => 'Expiry Customer',
            'email' => 'expiry-customer@example.test',
            'password' => 'password',
        ]);
        $product = Product::create([
            'name' => 'Expiry Package',
            'slug' => 'expiry-package',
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
        $expired = HostingOrder::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'product_id' => $product->id,
            'server_name' => 'Expired Server',
            'amount' => 10000,
            'billing_period' => 'monthly',
            'status' => 'active',
            'pterodactyl_server_id' => 500,
            'server_identifier' => 'expired500',
            'expires_at' => now()->subMinute(),
        ]);
        $current = HostingOrder::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'product_id' => $product->id,
            'server_name' => 'Current Server',
            'amount' => 10000,
            'billing_period' => 'monthly',
            'status' => 'active',
            'pterodactyl_server_id' => 501,
            'server_identifier' => 'current501',
            'expires_at' => now()->addDay(),
        ]);

        Setting::put('pterodactyl_url', 'https://panel.example.test');
        Setting::put('pterodactyl_api_key', Crypt::encryptString('ptla_'.str_repeat('e', 40)));
        Http::fake([
            'panel.example.test/api/application/servers/500/suspend' => Http::response([], 204),
        ]);

        $this->artisan('zy4:expire-servers')->assertExitCode(0);

        $this->assertSame('suspended', $expired->fresh()->status);
        $this->assertSame('active', $current->fresh()->status);
        Http::assertSent(fn ($request) =>
            $request->method() === 'POST'
            && str_ends_with($request->url(), '/servers/500/suspend')
        );
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'hosting_order.expired']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\HostingOrder;
use App\Models\PterodactylAllocation;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class RecoverProvisioningTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = User::create([
            'name' => 'Recovery Customer',
            'email' => 'recovery-customer@example.test',
            'password' => 'password',
        ]);
        app(WalletService::class)->credit($user, 20000, 'recovery-fixture-credit', 'Initial funds');
        app(WalletService::class)->debit($user, 10000, 'recovery-fixture-debit', 'Pending server purchase');

        $product = Product::create([
            'name' => 'Recovery Package',
            'slug' => 'recovery-package',
            'price' => 10000,
            'billing_period' => 'monthly',
            'ram_mb' => 1024,
            'disk_mb' => 1024,
            'cpu_percent' => 100,
            'io_weight' => 500,
            'backup_limit' => 0,
            'database_limit' => 0,
            'allocation_limit' => 1,
            'stock' => 0,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        PterodactylAllocation::create([
            'pterodactyl_id' => 701,
            'node_pterodactyl_id' => 70,
            'ip' => '192.0.2.70',
            'port' => 25570,
            'is_assigned' => false,
            'is_available' => true,
        ]);

        $order = HostingOrder::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'product_id' => $product->id,
            'allocation_id' => 701,
            'server_name' => 'Pending Recovery',
            'amount' => 10000,
            'billing_period' => 'monthly',
            'status' => 'provisioning',
        ]);
        $order->forceFill(['created_at' => now()->subMinutes(30)])->save();

        Setting::put('pterodactyl_url', 'https://panel.example.test');
        Setting::put('pterodactyl_api_key', Crypt::encryptString('ptla_'.str_repeat('p', 40)));

        return [$user, $product, $order];
    }

    public function test_recovery_finds_server_created_before_php_process_stopped(): void
    {
        [$user, $product, $order] = $this->fixture();
        Http::fake(function ($request) use ($order) {
            if ($request->method() === 'GET' && str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/servers')) {
                return Http::response(['data' => [[
                    'attributes' => [
                        'id' => 901,
                        'identifier' => 'srv901',
                        'external_id' => $order->uuid,
                        'created_at' => now()->toIso8601String(),
                    ],
                ]]]);
            }
            return Http::response([], 500);
        });

        $this->artisan('zy4:recover-provisioning --minutes=10')->assertExitCode(0);

        $this->assertSame('active', $order->fresh()->status);
        $this->assertSame(901, $order->fresh()->pterodactyl_server_id);
        $this->assertSame('srv901', $order->fresh()->server_identifier);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 10000]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'hosting_order.recovered']);
    }

    public function test_recovery_refunds_order_when_no_server_was_created(): void
    {
        [$user, $product, $order] = $this->fixture();
        Http::fake(function ($request) {
            if ($request->method() === 'GET' && str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/servers')) {
                return Http::response(['data' => []]);
            }
            return Http::response([], 500);
        });

        $this->artisan('zy4:recover-provisioning --minutes=10')->assertExitCode(0);

        $this->assertSame('failed', $order->fresh()->status);
        $this->assertNull($order->fresh()->allocation_id);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 20000]);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 1]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'hosting_order.recovery_refunded']);
    }
}

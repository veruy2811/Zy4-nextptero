<?php

namespace Tests\Feature;

use App\Models\HostingOrder;
use App\Models\PterodactylAllocation;
use App\Models\PterodactylEgg;
use App\Models\PterodactylNode;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\HostingProvisioningService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class HostingProvisioningTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = User::create([
            'name' => 'Hosting Customer',
            'email' => 'hosting-customer@example.test',
            'password' => 'password',
        ]);
        app(WalletService::class)->credit($user, 50000, 'fixture-credit-'.$user->id, 'Test wallet funding');

        $product = Product::create([
            'name' => 'Minecraft Basic',
            'slug' => 'minecraft-basic',
            'price' => 15000,
            'billing_period' => 'monthly',
            'ram_mb' => 2048,
            'disk_mb' => 10240,
            'cpu_percent' => 200,
            'io_weight' => 500,
            'backup_limit' => 1,
            'database_limit' => 1,
            'allocation_limit' => 1,
            'egg_uuid' => 'minecraft-paper-uuid',
            'docker_image' => null,
            'startup' => null,
            'environment' => ['SERVER_JARFILE' => 'paper.jar'],
            'allowed_node_ids' => [10],
            'stock' => 1,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        PterodactylEgg::create([
            'pterodactyl_id' => 17,
            'nest_id' => 5,
            'nest_name' => 'Minecraft',
            'uuid' => 'minecraft-paper-uuid',
            'name' => 'Paper',
            'docker_image' => 'ghcr.io/pterodactyl/yolks:java_21',
            'startup' => 'java -jar server.jar',
            'config' => ['variables' => [[
                'attributes' => [
                    'env_variable' => 'SERVER_JARFILE',
                    'default_value' => 'server.jar',
                ],
            ]]],
            'is_available' => true,
        ]);

        PterodactylNode::create([
            'pterodactyl_id' => 10,
            'name' => 'Singapore-01',
            'fqdn' => 'node1.example.test',
            'memory_mb' => 65536,
            'disk_mb' => 1000000,
            'external_usage_synced_at' => now(),
            'maintenance_mode' => false,
            'is_available' => true,
        ]);

        PterodactylAllocation::create([
            'pterodactyl_id' => 321,
            'node_pterodactyl_id' => 10,
            'ip' => '192.0.2.10',
            'port' => 25565,
            'is_assigned' => false,
            'is_available' => true,
        ]);

        Setting::put('pterodactyl_url', 'https://panel.example.test');
        Setting::put('pterodactyl_api_key', Crypt::encryptString('ptla_'.str_repeat('x', 40)));

        return [$user, $product];
    }

    private function fakeSuccessfulPterodactylApi(): void
    {
        Http::fake(function ($request) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            if ($request->method() === 'GET' && str_ends_with($path, '/users')) {
                return Http::response(['data' => [], 'meta' => ['pagination' => ['total' => 0]]]);
            }

            if ($request->method() === 'GET' && str_ends_with($path, '/servers')) {
                return Http::response(['data' => []]);
            }

            if ($request->method() === 'POST' && str_ends_with($path, '/users')) {
                return Http::response(['attributes' => ['id' => 77]], 201);
            }

            if ($request->method() === 'POST' && str_ends_with($path, '/servers')) {
                return Http::response(['attributes' => ['id' => 900, 'identifier' => 'srv900']], 201);
            }

            return Http::response(['errors' => [['detail' => 'Unexpected test request']]], 500);
        });
    }

    public function test_checkout_debits_wallet_and_provisions_on_an_allowed_node_allocation(): void
    {
        [$user, $product] = $this->fixture();
        $this->fakeSuccessfulPterodactylApi();

        $order = app(HostingProvisioningService::class)->purchase($user, $product, 'My Survival Server');

        $this->assertSame('active', $order->status);
        $this->assertSame(900, $order->pterodactyl_server_id);
        $this->assertSame('srv900', $order->server_identifier);
        $this->assertSame(321, $order->allocation_id);
        $this->assertNotNull($order->expires_at);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 35000]);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 0]);

        Http::assertSent(function ($request) {
            if ($request->method() !== 'POST' || ! str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/servers')) {
                return false;
            }

            return data_get($request->data(), 'allocation.default') === 321
                && data_get($request->data(), 'egg') === 17
                && data_get($request->data(), 'environment.SERVER_JARFILE') === 'paper.jar';
        });
    }

    public function test_failed_provisioning_refunds_wallet_and_releases_allocation_and_stock(): void
    {
        [$user, $product] = $this->fixture();

        Http::fake(function ($request) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            if ($request->method() === 'GET' && str_ends_with($path, '/users')) {
                return Http::response(['data' => []]);
            }

            if ($request->method() === 'GET' && str_ends_with($path, '/servers')) {
                return Http::response(['data' => []]);
            }

            if ($request->method() === 'POST' && str_ends_with($path, '/users')) {
                return Http::response(['attributes' => ['id' => 77]], 201);
            }

            if ($request->method() === 'POST' && str_ends_with($path, '/servers')) {
                return Http::response(['errors' => [['detail' => 'Invalid server configuration']]], 422);
            }

            return Http::response([], 500);
        });

        try {
            app(HostingProvisioningService::class)->purchase($user, $product, 'Broken Server');
            $this->fail('Expected provisioning to fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('provisioning', $exception->errors());
        }

        $order = HostingOrder::query()->firstOrFail();
        $this->assertSame('failed', $order->status);
        $this->assertNull($order->allocation_id);
        $this->assertNotEmpty($order->provisioning_error);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 50000]);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 1]);
        $this->assertDatabaseHas('wallet_transactions', [
            'wallet_id' => $user->wallet()->value('id'),
            'type' => 'credit',
            'description' => 'Refund otomatis karena provisioning gagal',
        ]);
    }

    public function test_checkout_recovers_server_when_create_response_is_lost(): void
    {
        [$user, $product] = $this->fixture();
        $serverLookupCount = 0;

        Http::fake(function ($request) use (&$serverLookupCount) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            if ($request->method() === 'GET' && str_ends_with($path, '/users')) {
                return Http::response(['data' => []]);
            }

            if ($request->method() === 'POST' && str_ends_with($path, '/users')) {
                return Http::response(['attributes' => ['id' => 77]], 201);
            }

            if ($request->method() === 'GET' && str_ends_with($path, '/servers')) {
                $serverLookupCount++;
                $query = [];
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
                return Http::response(['data' => $serverLookupCount === 1 ? [] : [[
                    'attributes' => ['id' => 901, 'identifier' => 'srv901', 'external_id' => $query['filter']['external_id'] ?? null],
                ]]]);
            }

            if ($request->method() === 'POST' && str_ends_with($path, '/servers')) {
                return Http::response(['errors' => [['detail' => 'Gateway timeout after remote create']]], 504);
            }

            return Http::response([], 500);
        });

        $order = app(HostingProvisioningService::class)->purchase($user, $product, 'Recovered Server');

        $this->assertSame('active', $order->status);
        $this->assertSame(901, $order->pterodactyl_server_id);
        $this->assertSame('srv901', $order->server_identifier);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 35000]);
        $this->assertDatabaseMissing('wallet_transactions', [
            'wallet_id' => $user->wallet()->value('id'),
            'type' => 'credit',
            'description' => 'Refund otomatis karena provisioning gagal',
        ]);
    }

    public function test_checkout_holds_debit_after_ambiguous_server_create_even_if_immediate_lookup_is_empty(): void
    {
        [$user, $product] = $this->fixture();

        Http::fake(function ($request) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            if ($request->method() === 'GET' && str_ends_with($path, '/users')) {
                return Http::response(['data' => []]);
            }

            if ($request->method() === 'POST' && str_ends_with($path, '/users')) {
                return Http::response(['attributes' => ['id' => 77]], 201);
            }

            if ($request->method() === 'GET' && str_ends_with($path, '/servers')) {
                return Http::response(['data' => []]);
            }

            if ($request->method() === 'POST' && str_ends_with($path, '/servers')) {
                return Http::response(['errors' => [['detail' => 'Gateway timeout']]], 504);
            }

            return Http::response([], 500);
        });

        try {
            app(HostingProvisioningService::class)->purchase($user, $product, 'Delayed Visibility Server');
            $this->fail('Expected ambiguous provisioning to require delayed recovery.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('provisioning', $exception->errors());
        }

        $order = HostingOrder::query()->firstOrFail();
        $this->assertSame('provisioning', $order->status);
        $this->assertSame(321, $order->allocation_id);
        $this->assertSame(35000, $user->wallet()->value('balance'));
        $this->assertNotEmpty($order->provisioning_error);
    }

    public function test_checkout_does_not_refund_when_pterodactyl_outcome_cannot_be_verified(): void
    {
        [$user, $product] = $this->fixture();
        $serverLookupCount = 0;

        Http::fake(function ($request) use (&$serverLookupCount) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            if ($request->method() === 'GET' && str_ends_with($path, '/users')) {
                return Http::response(['data' => []]);
            }

            if ($request->method() === 'POST' && str_ends_with($path, '/users')) {
                return Http::response(['attributes' => ['id' => 77]], 201);
            }

            if ($request->method() === 'GET' && str_ends_with($path, '/servers')) {
                $serverLookupCount++;
                return $serverLookupCount === 1
                    ? Http::response(['data' => []])
                    : Http::response(['errors' => [['detail' => 'Pterodactyl unavailable']]], 503);
            }

            if ($request->method() === 'POST' && str_ends_with($path, '/servers')) {
                return Http::response(['errors' => [['detail' => 'Gateway timeout']]], 504);
            }

            return Http::response([], 500);
        });

        try {
            app(HostingProvisioningService::class)->purchase($user, $product, 'Uncertain Server');
            $this->fail('Expected reconciliation to be required.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('provisioning', $exception->errors());
        }

        $order = HostingOrder::query()->firstOrFail();
        $this->assertSame('provisioning', $order->status);
        $this->assertSame(321, $order->allocation_id);
        $this->assertNotEmpty($order->provisioning_error);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 35000]);
        $this->assertDatabaseMissing('wallet_transactions', [
            'wallet_id' => $user->wallet()->value('id'),
            'type' => 'credit',
            'description' => 'Refund otomatis karena provisioning gagal',
        ]);
    }

    public function test_checkout_queues_order_when_allocation_is_unavailable_then_processes_it(): void
    {
        [$user, $product] = $this->fixture();
        PterodactylAllocation::query()->delete();

        $order = app(HostingProvisioningService::class)->purchase($user, $product, 'Queued Survival');
        $this->assertSame('queued', $order->status);
        $this->assertNull($order->allocation_id);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 35000]);

        $product->update(['ram_mb' => 8192, 'allowed_node_ids' => [999], 'is_active' => false]);
        PterodactylAllocation::create([
            'pterodactyl_id' => 322,
            'node_pterodactyl_id' => 10,
            'ip' => '192.0.2.10',
            'port' => 25566,
            'is_assigned' => false,
            'is_available' => true,
        ]);
        $this->fakeSuccessfulPterodactylApi();
        $this->artisan('zy4:process-queued-orders')->assertExitCode(0);
        $processed = $order->fresh();

        $this->assertSame('active', $processed?->status);
        $this->assertSame(322, $processed?->allocation_id);
        $this->assertSame(900, $processed?->pterodactyl_server_id);
        Http::assertSent(function ($request) {
            return $request->method() === 'POST'
                && str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/servers')
                && data_get($request->data(), 'limits.memory') === 2048;
        });
    }

    public function test_checkout_prefers_node_with_higher_admin_priority_when_capacity_is_equal(): void
    {
        [$user, $product] = $this->fixture();
        $product->update(['allowed_node_ids' => [10, 11]]);
        PterodactylNode::create([
            'pterodactyl_id' => 11,
            'name' => 'Preferred Node',
            'fqdn' => 'preferred.example.test',
            'memory_mb' => 65536,
            'disk_mb' => 1000000,
            'external_usage_synced_at' => now(),
            'priority' => 500,
            'is_available' => true,
            'maintenance_mode' => false,
        ]);
        PterodactylAllocation::create([
            'pterodactyl_id' => 322,
            'node_pterodactyl_id' => 11,
            'ip' => '192.0.2.11',
            'port' => 25566,
            'is_assigned' => false,
            'is_available' => true,
        ]);
        $this->fakeSuccessfulPterodactylApi();

        $order = app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'Priority Server');

        $this->assertSame(322, $order->allocation_id);
        $this->assertSame('active', $order->status);
    }

    public function test_queue_worker_honors_admin_selected_allocation_outside_product_allowlist(): void
    {
        [$user, $product] = $this->fixture();
        PterodactylAllocation::query()->delete();
        $order = app(HostingProvisioningService::class)->purchase($user, $product, 'Manual Queue Server');
        $this->assertSame('queued', $order->status);

        PterodactylNode::create([
            'pterodactyl_id' => 20,
            'name' => 'Admin Override Node',
            'fqdn' => 'node20.example.test',
            'memory_mb' => 65536,
            'disk_mb' => 1000000,
            'external_usage_synced_at' => now(),
            'is_available' => true,
            'maintenance_mode' => false,
        ]);
        PterodactylAllocation::create([
            'pterodactyl_id' => 323,
            'node_pterodactyl_id' => 20,
            'ip' => '192.0.2.20',
            'port' => 25567,
            'is_assigned' => false,
            'is_available' => true,
        ]);
        $order->forceFill(['allocation_id' => 323])->save();
        $this->fakeSuccessfulPterodactylApi();

        $processed = app(HostingProvisioningService::class)->processQueuedOrder($order->fresh());

        $this->assertSame('active', $processed?->status);
        $this->assertSame(323, $processed?->allocation_id);
    }

    public function test_checkout_refuses_allocations_outside_the_admin_node_allowlist(): void
    {
        [$user, $product] = $this->fixture();
        $product->update(['allowed_node_ids' => [999]]);

        try {
            app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'Not Allowed');
            $this->fail('Expected allocation selection to reject the non-allowed node.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('allocation', $exception->errors());
        }

        $this->assertDatabaseCount('hosting_orders', 0);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 50000]);
    }

    public function test_allocator_prefers_node_with_more_free_ram_and_disk(): void
    {
        [$user, $product] = $this->fixture();
        $product->update(['allowed_node_ids' => [10, 20]]);

        PterodactylNode::create([
            'pterodactyl_id' => 20,
            'name' => 'Jakarta-02',
            'fqdn' => 'node2.example.test',
            'memory_mb' => 65536,
            'disk_mb' => 1000000,
            'external_usage_synced_at' => now(),
            'maintenance_mode' => false,
            'is_available' => true,
        ]);
        PterodactylAllocation::create([
            'pterodactyl_id' => 422,
            'node_pterodactyl_id' => 20,
            'ip' => '192.0.2.20',
            'port' => 25566,
            'is_assigned' => false,
            'is_available' => true,
        ]);

        HostingOrder::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'user_id' => $user->id,
            'product_id' => $product->id,
            'allocation_id' => 321,
            'server_name' => 'Existing Heavy Server',
            'amount' => 15000,
            'billing_period' => 'monthly',
            'status' => 'active',
            'pterodactyl_server_id' => 899,
            'server_identifier' => 'srv899',
            'product_snapshot' => ['ram_mb' => 60000, 'disk_mb' => 900000],
            'expires_at' => now()->addMonth(),
        ]);

        $this->fakeSuccessfulPterodactylApi();
        $order = app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'Balanced Server');

        $this->assertSame(422, $order->allocation_id);
    }


    public function test_checkout_rejects_unavailable_egg_before_debiting_wallet(): void
    {
        [$user, $product] = $this->fixture();
        $product->update(['egg_uuid' => 'missing-egg-uuid']);
        $before = $user->wallet()->first()->balance;

        try {
            app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'Invalid Egg Server');
            $this->fail('Checkout should reject an unavailable Egg.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('product', $exception->errors());
        }

        $this->assertSame($before, $user->wallet()->first()->fresh()->balance);
        $this->assertDatabaseMissing('hosting_orders', ['server_name' => 'Invalid Egg Server']);
    }


    public function test_admin_node_priority_overrides_load_balance_order(): void
    {
        [$user, $product] = $this->fixture();
        $product->update(['allowed_node_ids' => [10, 20]]);
        PterodactylNode::where('pterodactyl_id', 10)->update(['priority' => 900]);

        PterodactylNode::create([
            'pterodactyl_id' => 20,
            'name' => 'Jakarta-02',
            'fqdn' => 'node2.example.test',
            'memory_mb' => 65536,
            'disk_mb' => 1000000,
            'external_usage_synced_at' => now(),
            'priority' => 100,
            'maintenance_mode' => false,
            'is_available' => true,
        ]);
        PterodactylAllocation::create([
            'pterodactyl_id' => 323,
            'node_pterodactyl_id' => 10,
            'ip' => '192.0.2.10',
            'port' => 25567,
            'is_assigned' => false,
            'is_available' => true,
        ]);
        PterodactylAllocation::create([
            'pterodactyl_id' => 422,
            'node_pterodactyl_id' => 20,
            'ip' => '192.0.2.20',
            'port' => 25566,
            'is_assigned' => false,
            'is_available' => true,
        ]);
        HostingOrder::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'user_id' => $user->id,
            'product_id' => $product->id,
            'allocation_id' => 321,
            'server_name' => 'Existing Heavy Server',
            'amount' => 15000,
            'billing_period' => 'monthly',
            'status' => 'active',
            'pterodactyl_server_id' => 899,
            'server_identifier' => 'srv899',
            'product_snapshot' => ['ram_mb' => 60000, 'disk_mb' => 900000],
            'expires_at' => now()->addMonth(),
        ]);

        $this->fakeSuccessfulPterodactylApi();
        $order = app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'Priority Server');

        $this->assertSame(323, $order->allocation_id);
    }

    public function test_order_is_queued_when_requested_resources_exceed_allowed_node_capacity(): void
    {
        [$user, $product] = $this->fixture();
        $product->update(['ram_mb' => 70000]);

        $order = app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'Oversized Server');

        $this->assertSame('queued', $order->status);
        $this->assertNull($order->allocation_id);
        $this->assertSame(70000, $order->product_snapshot['ram_mb']);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 35000]);
    }

    public function test_manual_allocation_override_still_respects_node_resource_capacity(): void
    {
        [$user, $product] = $this->fixture();
        PterodactylAllocation::query()->delete();
        $order = app(HostingProvisioningService::class)->purchase($user, $product, 'Manual Capacity Server');

        PterodactylNode::create([
            'pterodactyl_id' => 20,
            'name' => 'Capacity Limited Node',
            'fqdn' => 'capacity.example.test',
            'memory_mb' => 65536,
            'disk_mb' => 100000,
            'external_usage_synced_at' => now(),
            'is_available' => true,
            'maintenance_mode' => false,
        ]);
        PterodactylAllocation::create([
            'pterodactyl_id' => 324,
            'node_pterodactyl_id' => 20,
            'ip' => '192.0.2.24',
            'port' => 25568,
            'is_assigned' => false,
            'is_available' => true,
        ]);
        $snapshot = $order->product_snapshot;
        $snapshot['ram_mb'] = 70000;
        $order->forceFill(['allocation_id' => 324, 'product_snapshot' => $snapshot])->save();

        $processed = app(HostingProvisioningService::class)->processQueuedOrder($order->fresh());

        $this->assertNull($processed);
        $this->assertSame('queued', $order->fresh()->status);
    }

    public function test_checkout_queues_when_external_pterodactyl_servers_consume_node_ram(): void
    {
        [$user, $product] = $this->fixture();
        PterodactylNode::where('pterodactyl_id', 10)->update(['external_used_memory_mb' => 64000]);

        $order = app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'External RAM Usage');

        $this->assertSame('queued', $order->status);
        $this->assertNull($order->allocation_id);
    }

    public function test_checkout_queues_when_external_pterodactyl_servers_consume_node_disk(): void
    {
        [$user, $product] = $this->fixture();
        PterodactylNode::where('pterodactyl_id', 10)->update(['external_used_disk_mb' => 995000]);

        $order = app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'External Disk Usage');

        $this->assertSame('queued', $order->status);
        $this->assertNull($order->allocation_id);
    }

    public function test_unlimited_product_resources_reserve_full_node_capacity(): void
    {
        [$user, $product] = $this->fixture();
        $product->update(['ram_mb' => 0, 'disk_mb' => 0]);
        PterodactylNode::where('pterodactyl_id', 10)->update([
            'external_used_memory_mb' => 1,
            'external_used_disk_mb' => 1,
        ]);

        $order = app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'Unlimited Package');

        $this->assertSame('queued', $order->status);
        $this->assertNull($order->allocation_id);
    }

    public function test_checkout_queues_when_external_capacity_snapshot_is_stale(): void
    {
        [$user, $product] = $this->fixture();
        PterodactylNode::where('pterodactyl_id', 10)->update([
            'external_used_memory_mb' => 0,
            'external_used_disk_mb' => 0,
            'external_usage_synced_at' => now()->subMinutes(11),
        ]);

        $order = app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'Stale Capacity Snapshot');

        $this->assertSame('queued', $order->status);
        $this->assertNull($order->allocation_id);
    }

    public function test_nodes_without_known_ram_or_disk_capacity_are_not_selected(): void
    {
        [$user, $product] = $this->fixture();
        PterodactylNode::where('pterodactyl_id', 10)->update(['memory_mb' => 0]);

        $order = app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'Unknown Capacity Node');

        $this->assertSame('queued', $order->status);
        $this->assertNull($order->allocation_id);
    }

    public function test_manual_allocation_override_rejects_unlimited_product_when_node_is_already_used(): void
    {
        [$user, $product] = $this->fixture();
        PterodactylAllocation::query()->delete();
        $order = app(HostingProvisioningService::class)->purchase($user, $product, 'Unlimited Manual Server');

        PterodactylNode::create([
            'pterodactyl_id' => 20,
            'name' => 'Manual Unlimited Node',
            'fqdn' => 'manual-unlimited.example.test',
            'memory_mb' => 65536,
            'disk_mb' => 100000,
            'external_usage_synced_at' => now(),
            'external_used_memory_mb' => 1,
            'is_available' => true,
            'maintenance_mode' => false,
        ]);
        PterodactylAllocation::create([
            'pterodactyl_id' => 325,
            'node_pterodactyl_id' => 20,
            'ip' => '192.0.2.25',
            'port' => 25569,
            'is_assigned' => false,
            'is_available' => true,
        ]);
        $snapshot = $order->product_snapshot;
        $snapshot['ram_mb'] = 0;
        $snapshot['disk_mb'] = 1024;
        $order->forceFill(['allocation_id' => 325, 'product_snapshot' => $snapshot])->save();

        $processed = app(HostingProvisioningService::class)->processQueuedOrder($order->fresh());

        $this->assertNull($processed);
        $this->assertSame('queued', $order->fresh()->status);
    }

}

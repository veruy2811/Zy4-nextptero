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

    public function test_checkout_creates_queued_order_without_selecting_node_or_allocation(): void
    {
        [$user, $product] = $this->fixture();
        $order = app(HostingProvisioningService::class)->purchase($user, $product, 'My Survival Server');

        $this->assertSame('queued', $order->status);
        $this->assertNull($order->allocation_id);
        $this->assertNull($order->pterodactyl_server_id);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 35000]);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 0]);
        Http::assertNothingSent();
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

        $order = app(HostingProvisioningService::class)->purchase($user, $product, 'Broken Server');
        $order->forceFill(['allocation_id' => 321])->save();

        try {
            app(HostingProvisioningService::class)->processQueuedOrder($order);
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
        $order->forceFill(['allocation_id' => 321])->save();
        $order = app(HostingProvisioningService::class)->processQueuedOrder($order);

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

        $order = app(HostingProvisioningService::class)->purchase($user, $product, 'Delayed Visibility Server');
        $order->forceFill(['allocation_id' => 321])->save();

        try {
            app(HostingProvisioningService::class)->processQueuedOrder($order);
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

        $order = app(HostingProvisioningService::class)->purchase($user, $product, 'Uncertain Server');
        $order->forceFill(['allocation_id' => 321])->save();

        try {
            app(HostingProvisioningService::class)->processQueuedOrder($order);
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

    public function test_queue_worker_does_not_auto_select_an_available_allocation(): void
    {
        [$user, $product] = $this->fixture();
        $order = app(HostingProvisioningService::class)->purchase($user, $product, 'Queued Survival');

        $this->assertSame('queued', $order->status);
        $this->assertNull($order->allocation_id);
        $this->artisan('zy4:process-queued-orders')->assertExitCode(0);
        $this->assertSame('queued', $order->fresh()?->status);
        $this->assertNull($order->fresh()?->allocation_id);
        Http::assertNothingSent();
    }

    public function test_checkout_does_not_auto_select_node_by_admin_priority(): void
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

        $order = app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'Priority Server');

        $this->assertSame('queued', $order->status);
        $this->assertNull($order->allocation_id);
        Http::assertNothingSent();
    }

    public function test_queue_worker_rejects_admin_allocation_outside_product_allowlist(): void
    {
        [$user, $product] = $this->fixture();
        PterodactylAllocation::query()->delete();
        $order = app(HostingProvisioningService::class)->purchase($user, $product, 'Manual Queue Server');

        PterodactylNode::create([
            'pterodactyl_id' => 20,
            'name' => 'Disallowed Node',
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

        $processed = app(HostingProvisioningService::class)->processQueuedOrder($order->fresh());

        $this->assertNull($processed);
        $this->assertSame('queued', $order->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_checkout_waits_for_admin_selection_even_when_allowed_node_is_not_synced(): void
    {
        [$user, $product] = $this->fixture();
        $product->update(['allowed_node_ids' => [999]]);

        $order = app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'Not Yet Assigned');

        $this->assertSame('queued', $order->status);
        $this->assertNull($order->allocation_id);
        $this->assertDatabaseHas('hosting_orders', ['id' => $order->id]);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 35000]);
        Http::assertNothingSent();
    }

    public function test_checkout_does_not_auto_place_based_on_node_capacity(): void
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

        $order = app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'Balanced Server');

        $this->assertSame('queued', $order->status);
        $this->assertNull($order->allocation_id);
        Http::assertNothingSent();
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


    public function test_admin_node_priority_does_not_auto_assign_customer_orders(): void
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

        $order = app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'Priority Server');

        $this->assertSame('queued', $order->status);
        $this->assertNull($order->allocation_id);
        Http::assertNothingSent();
    }

    public function test_manual_allocation_is_rejected_when_requested_resources_exceed_node_capacity(): void
    {
        [$user, $product] = $this->fixture();
        $product->update(['ram_mb' => 70000]);

        $order = app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'Oversized Server');
        $order->forceFill(['allocation_id' => 321])->save();
        $processed = app(HostingProvisioningService::class)->processQueuedOrder($order->fresh());

        $this->assertNull($processed);
        $this->assertSame('queued', $order->fresh()->status);
        $this->assertSame(70000, $order->fresh()->product_snapshot['ram_mb']);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 35000]);
        Http::assertNothingSent();
    }

    public function test_manual_allocation_still_respects_node_resource_capacity(): void
    {
        [$user, $product] = $this->fixture();
        $product->update(['allowed_node_ids' => [10, 20]]);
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

    public function test_manual_allocation_is_rejected_when_external_servers_consume_node_ram(): void
    {
        [$user, $product] = $this->fixture();
        PterodactylNode::where('pterodactyl_id', 10)->update(['external_used_memory_mb' => 64000]);

        $order = app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'External RAM Usage');
        $order->forceFill(['allocation_id' => 321])->save();
        $processed = app(HostingProvisioningService::class)->processQueuedOrder($order->fresh());

        $this->assertNull($processed);
        $this->assertSame('queued', $order->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_manual_allocation_is_rejected_when_external_servers_consume_node_disk(): void
    {
        [$user, $product] = $this->fixture();
        PterodactylNode::where('pterodactyl_id', 10)->update(['external_used_disk_mb' => 995000]);

        $order = app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'External Disk Usage');
        $order->forceFill(['allocation_id' => 321])->save();
        $processed = app(HostingProvisioningService::class)->processQueuedOrder($order->fresh());

        $this->assertNull($processed);
        $this->assertSame('queued', $order->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_manual_allocation_rejects_unlimited_product_that_reserves_full_node_capacity(): void
    {
        [$user, $product] = $this->fixture();
        $product->update(['ram_mb' => 0, 'disk_mb' => 0]);
        PterodactylNode::where('pterodactyl_id', 10)->update([
            'external_used_memory_mb' => 1,
            'external_used_disk_mb' => 1,
        ]);

        $order = app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'Unlimited Package');
        $order->forceFill(['allocation_id' => 321])->save();
        $processed = app(HostingProvisioningService::class)->processQueuedOrder($order->fresh());

        $this->assertNull($processed);
        $this->assertSame('queued', $order->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_manual_allocation_is_rejected_when_external_capacity_snapshot_is_stale(): void
    {
        [$user, $product] = $this->fixture();
        PterodactylNode::where('pterodactyl_id', 10)->update([
            'external_used_memory_mb' => 0,
            'external_used_disk_mb' => 0,
            'external_usage_synced_at' => now()->subMinutes(11),
        ]);

        $order = app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'Stale Capacity Snapshot');
        $order->forceFill(['allocation_id' => 321])->save();
        $processed = app(HostingProvisioningService::class)->processQueuedOrder($order->fresh());

        $this->assertNull($processed);
        $this->assertSame('queued', $order->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_manual_allocation_is_rejected_when_node_capacity_is_unknown(): void
    {
        [$user, $product] = $this->fixture();
        PterodactylNode::where('pterodactyl_id', 10)->update(['memory_mb' => 0]);

        $order = app(HostingProvisioningService::class)->purchase($user, $product->fresh(), 'Unknown Capacity Node');
        $order->forceFill(['allocation_id' => 321])->save();
        $processed = app(HostingProvisioningService::class)->processQueuedOrder($order->fresh());

        $this->assertNull($processed);
        $this->assertSame('queued', $order->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_manual_allocation_rejects_unlimited_product_when_node_is_already_used(): void
    {
        [$user, $product] = $this->fixture();
        $product->update(['allowed_node_ids' => [10, 20]]);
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

    public function test_required_synced_egg_variables_block_worker_until_admin_supplies_them(): void
    {
        [$user, $product] = $this->fixture();
        $egg = PterodactylEgg::where('uuid', 'minecraft-paper-uuid')->firstOrFail();
        $config = $egg->config;
        $config['variables'][] = ['attributes' => [
            'name' => 'RCON Password',
            'env_variable' => 'RCON_PASS',
            'default_value' => '',
            'rules' => 'required|string|min:8',
            'user_viewable' => true,
            'user_editable' => true,
        ]];
        $egg->update(['config' => $config]);

        $order = app(HostingProvisioningService::class)->purchase($user, $product, 'RCON Variable Server');
        $order->forceFill(['allocation_id' => 321])->save();

        $blocked = app(HostingProvisioningService::class)->processQueuedOrder($order->fresh());

        $this->assertNull($blocked);
        $this->assertSame('queued', $order->fresh()->status);
        $this->assertStringContainsString('RCON_PASS', $order->fresh()->provisioning_error);
        Http::assertNothingSent();

        $snapshot = $order->fresh()->product_snapshot;
        $snapshot['environment_encrypted']['RCON_PASS'] = Crypt::encryptString('unique-rcon-password-123');
        unset($snapshot['environment']['RCON_PASS']);
        $this->assertNotSame('unique-rcon-password-123', $snapshot['environment_encrypted']['RCON_PASS']);
        $order->fresh()->forceFill(['product_snapshot' => $snapshot, 'provisioning_error' => null])->save();
        $this->fakeSuccessfulPterodactylApi();

        $processed = app(HostingProvisioningService::class)->processQueuedOrder($order->fresh());

        $this->assertSame('active', $processed?->status);
        Http::assertSent(function ($request) {
            return str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/servers')
                && ($request['environment']['RCON_PASS'] ?? null) === 'unique-rcon-password-123';
        });
    }

}

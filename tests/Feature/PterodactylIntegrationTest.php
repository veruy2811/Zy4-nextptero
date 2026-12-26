<?php

namespace Tests\Feature;

use App\Models\HostingOrder;
use App\Models\PterodactylEgg;
use App\Models\PterodactylNode;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PterodactylIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::create([
            'name' => 'Pterodactyl Admin',
            'email' => 'ptero-admin@example.test',
            'password' => 'password',
        ]);
        $user->forceFill(['is_admin' => true, 'email_verified_at' => now()])->save();

        return $user;
    }

    public function test_admin_can_save_pterodactyl_url_and_encrypted_application_key(): void
    {
        $this->actingAs($this->admin())
            ->put('http://account.zy4.test/admin/pterodactyl', [
                'base_url' => 'https://panel.example.test/',
                'api_key' => 'ptla_'.str_repeat('a', 40),
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('settings', ['key' => 'pterodactyl_url', 'value' => 'https://panel.example.test']);
        $stored = Setting::value('pterodactyl_api_key');
        $this->assertNotSame('ptla_'.str_repeat('a', 40), $stored);
        $this->assertSame('ptla_'.str_repeat('a', 40), Crypt::decryptString($stored));
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'pterodactyl.settings.updated']);
    }

    public function test_http_panel_url_is_rejected_except_localhost(): void
    {
        $this->actingAs($this->admin())
            ->put('http://account.zy4.test/admin/pterodactyl', [
                'base_url' => 'http://panel.example.test',
                'api_key' => 'ptla_'.str_repeat('a', 40),
            ])
            ->assertSessionHasErrors('base_url');

        $this->assertDatabaseMissing('settings', ['key' => 'pterodactyl_url']);
    }

    public function test_admin_can_test_application_api_connection_without_mutating_pterodactyl(): void
    {
        Setting::put('pterodactyl_url', 'https://panel.example.test');
        Setting::put('pterodactyl_api_key', Crypt::encryptString('ptla_'.str_repeat('b', 40)));

        Http::fake([
            'panel.example.test/api/application/users*' => Http::response([
                'object' => 'list',
                'data' => [],
                'meta' => ['pagination' => ['total' => 0]],
            ], 200, ['X-Pterodactyl-Version' => '1.11.10']),
            'panel.example.test/api/application/nodes/10/allocations*' => Http::response(['data' => [], 'meta' => ['pagination' => ['total' => 0]]]),
            'panel.example.test/api/application/nodes*' => Http::response([
                'data' => [['attributes' => ['id' => 10]]],
                'meta' => ['pagination' => ['total' => 1]],
            ]),
            'panel.example.test/api/application/servers*' => Http::response([
                'data' => [],
                'meta' => ['pagination' => ['total' => 0]],
            ]),
            'panel.example.test/api/application/nests*' => Http::response([
                'data' => [],
                'meta' => ['pagination' => ['total' => 0]],
            ]),
        ]);

        $this->actingAs($this->admin())
            ->post('http://account.zy4.test/admin/pterodactyl/test')
            ->assertRedirect()
            ->assertSessionHas('status');

        Http::assertSent(fn ($request) =>
            $request->method() === 'GET'
            && str_contains($request->url(), '/api/application/users')
            && $request->hasHeader('Authorization', 'Bearer ptla_'.str_repeat('b', 40))
        );
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'pterodactyl.connection.tested']);
    }

    public function test_connection_fails_when_application_key_cannot_read_servers(): void
    {
        Setting::put('pterodactyl_url', 'https://panel.example.test');
        Setting::put('pterodactyl_api_key', Crypt::encryptString('ptla_'.str_repeat('k', 40)));

        Http::fake([
            'panel.example.test/api/application/users*' => Http::response(['data' => [], 'meta' => ['pagination' => ['total' => 0]]]),
            'panel.example.test/api/application/nodes*' => Http::response(['data' => [], 'meta' => ['pagination' => ['total' => 0]]]),
            'panel.example.test/api/application/servers*' => Http::response(['errors' => [['detail' => 'Forbidden']]], 403),
        ]);

        $this->actingAs($this->admin())
            ->post('http://account.zy4.test/admin/pterodactyl/test')
            ->assertRedirect()
            ->assertSessionHasErrors('connection');

        $this->assertNull(Setting::value('pterodactyl_last_test'));
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'pterodactyl.connection.tested',
        ]);
    }

    public function test_admin_can_sync_nests_and_eggs_with_environment_variables(): void
    {
        Setting::put('pterodactyl_url', 'https://panel.example.test');
        Setting::put('pterodactyl_api_key', Crypt::encryptString('ptla_'.str_repeat('c', 40)));

        Http::fake([
            // Match the nested Egg endpoint before the broader Nest endpoint.
            'panel.example.test/api/application/nests/5/eggs*' => Http::response([
                'data' => [[
                    'attributes' => [
                        'id' => 17,
                        'uuid' => 'egg-uuid-minecraft',
                        'name' => 'Paper',
                        'description' => 'Paper Minecraft server',
                        'docker_image' => 'ghcr.io/pterodactyl/yolks:java_21',
                        'startup' => 'java -jar server.jar',
                        'config' => ['files' => [], 'startup' => ['done' => 'Done']],
                        'script' => ['privileged' => true],
                    ],
                    'relationships' => [
                        'variables' => ['data' => [[
                            'attributes' => ['name' => 'Server Jar', 'env_variable' => 'SERVER_JARFILE', 'default_value' => 'server.jar'],
                        ]]],
                    ],
                ]],
                'meta' => ['pagination' => ['total_pages' => 1]],
            ]),
            'panel.example.test/api/application/nests*' => Http::response([
                'data' => [['attributes' => ['id' => 5, 'name' => 'Minecraft']]],
                'meta' => ['pagination' => ['total_pages' => 1]],
            ]),
        ]);

        $this->actingAs($this->admin())
            ->post('http://account.zy4.test/admin/pterodactyl/sync-eggs')
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('pterodactyl_eggs', [
            'pterodactyl_id' => 17,
            'nest_id' => 5,
            'uuid' => 'egg-uuid-minecraft',
            'name' => 'Paper',
            'is_available' => true,
        ]);
        $egg = PterodactylEgg::query()->where('pterodactyl_id', 17)->firstOrFail();
        $this->assertSame('SERVER_JARFILE', data_get($egg->config, 'variables.0.attributes.env_variable'));
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'pterodactyl.eggs.synced']);
    }

    public function test_failed_egg_sync_preserves_previous_catalog(): void
    {
        PterodactylEgg::create([
            'pterodactyl_id' => 99,
            'nest_id' => 9,
            'nest_name' => 'Existing',
            'uuid' => 'existing-egg-uuid',
            'name' => 'Existing Egg',
            'is_available' => true,
        ]);
        Setting::put('pterodactyl_url', 'https://panel.example.test');
        Setting::put('pterodactyl_api_key', Crypt::encryptString('ptla_'.str_repeat('d', 40)));

        Http::fake([
            'panel.example.test/api/application/nests*' => Http::response(['errors' => [['detail' => 'Unauthorized']]], 401),
        ]);

        $this->actingAs($this->admin())
            ->post('http://account.zy4.test/admin/pterodactyl/sync-eggs')
            ->assertRedirect()
            ->assertSessionHasErrors('sync');

        $this->assertDatabaseHas('pterodactyl_eggs', [
            'pterodactyl_id' => 99,
            'is_available' => true,
        ]);
    }

    public function test_customer_cannot_access_pterodactyl_settings(): void
    {
        $customer = User::create([
            'name' => 'Customer',
            'email' => 'customer-ptero@example.test',
            'password' => 'password',
        ]);
        $customer->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($customer)
            ->get('http://account.zy4.test/admin/pterodactyl')
            ->assertForbidden();
    }
    public function test_node_sync_counts_servers_created_outside_zy4_for_resource_capacity(): void
    {
        Setting::put('pterodactyl_url', 'https://panel.example.test');
        Setting::put('pterodactyl_api_key', Crypt::encryptString('ptla_'.str_repeat('e', 40)));

        Http::fake([
            'panel.example.test/api/application/nodes*' => Http::response([
                'data' => [[
                    'attributes' => [
                        'id' => 10,
                        'name' => 'Singapore-01',
                        'fqdn' => 'node1.example.test',
                        'scheme' => 'https',
                        'memory' => 65536,
                        'disk' => 1000000,
                        'maintenance_mode' => false,
                    ],
                ]],
                'meta' => ['pagination' => ['total_pages' => 1]],
            ]),
            'panel.example.test/api/application/servers*' => Http::response([
                'data' => [[
                    'attributes' => [
                        'id' => 55,
                        'external_id' => 'manual-server-55',
                        'node' => 10,
                        'limits' => ['memory' => 4096, 'disk' => 20480],
                    ],
                ]],
                'meta' => ['pagination' => ['total_pages' => 1]],
            ]),
        ]);

        $this->actingAs($this->admin())
            ->post('http://account.zy4.test/admin/pterodactyl/sync-nodes')
            ->assertRedirect()
            ->assertSessionHas('status');

        $node = PterodactylNode::query()->where('pterodactyl_id', 10)->firstOrFail();
        $this->assertSame(4096, $node->external_used_memory_mb);
        $this->assertSame(20480, $node->external_used_disk_mb);
        $this->assertNotNull($node->external_usage_synced_at);
    }

    public function test_failed_external_server_usage_sync_preserves_previous_node_capacity_snapshot(): void
    {
        PterodactylNode::create([
            'pterodactyl_id' => 10,
            'name' => 'Existing Node',
            'fqdn' => 'node1.example.test',
            'memory_mb' => 65536,
            'disk_mb' => 1000000,
            'external_used_memory_mb' => 8192,
            'external_used_disk_mb' => 40960,
            'is_available' => true,
        ]);
        Setting::put('pterodactyl_url', 'https://panel.example.test');
        Setting::put('pterodactyl_api_key', Crypt::encryptString('ptla_'.str_repeat('f', 40)));

        Http::fake([
            'panel.example.test/api/application/nodes*' => Http::response([
                'data' => [[
                    'attributes' => ['id' => 10, 'name' => 'Updated Node', 'fqdn' => 'node1.example.test', 'memory' => 65536, 'disk' => 1000000],
                ]],
                'meta' => ['pagination' => ['total_pages' => 1]],
            ]),
            'panel.example.test/api/application/servers*' => Http::response(['errors' => [['detail' => 'Forbidden']]], 403),
        ]);

        $this->actingAs($this->admin())
            ->post('http://account.zy4.test/admin/pterodactyl/sync-nodes')
            ->assertRedirect()
            ->assertSessionHasErrors('nodes');

        $node = PterodactylNode::query()->where('pterodactyl_id', 10)->firstOrFail();
        $this->assertSame('Existing Node', $node->name);
        $this->assertSame(8192, $node->external_used_memory_mb);
        $this->assertSame(40960, $node->external_used_disk_mb);
    }

    public function test_scheduled_capacity_command_refreshes_external_server_usage(): void
    {
        PterodactylNode::create([
            'pterodactyl_id' => 10,
            'name' => 'Singapore-01',
            'fqdn' => 'node1.example.test',
            'memory_mb' => 65536,
            'disk_mb' => 1000000,
            'is_available' => true,
        ]);
        Setting::put('pterodactyl_url', 'https://panel.example.test');
        Setting::put('pterodactyl_api_key', Crypt::encryptString('ptla_'.str_repeat('g', 40)));

        Http::fake([
            'panel.example.test/api/application/servers*' => Http::response([
                'data' => [[
                    'attributes' => [
                        'id' => 56,
                        'external_id' => 'manual-server-56',
                        'node' => 10,
                        'limits' => ['memory' => 8192, 'disk' => 51200],
                    ],
                ]],
                'meta' => ['pagination' => ['total_pages' => 1]],
            ]),
        ]);

        $this->artisan('zy4:sync-pterodactyl-capacity')->assertExitCode(0);

        $node = PterodactylNode::query()->where('pterodactyl_id', 10)->firstOrFail();
        $this->assertSame(8192, $node->external_used_memory_mb);
        $this->assertSame(51200, $node->external_used_disk_mb);
        $this->assertNotNull(Setting::value('pterodactyl_capacity_last_sync'));
    }

    public function test_scheduled_capacity_command_keeps_previous_snapshot_when_api_fails(): void
    {
        PterodactylNode::create([
            'pterodactyl_id' => 10,
            'name' => 'Singapore-01',
            'fqdn' => 'node1.example.test',
            'memory_mb' => 65536,
            'disk_mb' => 1000000,
            'external_used_memory_mb' => 4096,
            'external_used_disk_mb' => 20480,
            'is_available' => true,
        ]);
        Setting::put('pterodactyl_url', 'https://panel.example.test');
        Setting::put('pterodactyl_api_key', Crypt::encryptString('ptla_'.str_repeat('h', 40)));

        Http::fake([
            'panel.example.test/api/application/servers*' => Http::response(['errors' => [['detail' => 'Forbidden']]], 403),
        ]);

        $this->artisan('zy4:sync-pterodactyl-capacity')->assertExitCode(1);

        $node = PterodactylNode::query()->where('pterodactyl_id', 10)->firstOrFail();
        $this->assertSame(4096, $node->external_used_memory_mb);
        $this->assertSame(20480, $node->external_used_disk_mb);
        $this->assertNull(Setting::value('pterodactyl_capacity_last_sync'));
    }

    public function test_scheduled_capacity_sync_does_not_double_count_zy4_managed_servers(): void
    {
        $customer = User::create([
            'name' => 'Managed Customer',
            'email' => 'managed-customer@example.test',
            'password' => 'password',
        ]);
        $product = Product::create([
            'name' => 'Managed Package',
            'slug' => 'managed-package',
            'price' => 10000,
        ]);
        HostingOrder::create([
            'uuid' => 'managed-order-uuid',
            'user_id' => $customer->id,
            'product_id' => $product->id,
            'pterodactyl_server_id' => 55,
            'server_identifier' => 'managed55',
            'server_name' => 'Managed Server',
            'amount' => 10000,
            'billing_period' => 'monthly',
            'status' => 'active',
        ]);
        PterodactylNode::create([
            'pterodactyl_id' => 10,
            'name' => 'Singapore-01',
            'fqdn' => 'node1.example.test',
            'memory_mb' => 65536,
            'disk_mb' => 1000000,
            'is_available' => true,
        ]);
        Setting::put('pterodactyl_url', 'https://panel.example.test');
        Setting::put('pterodactyl_api_key', Crypt::encryptString('ptla_'.str_repeat('i', 40)));

        Http::fake([
            'panel.example.test/api/application/servers*' => Http::response([
                'data' => [[
                    'attributes' => [
                        'id' => 55,
                        'external_id' => 'managed-order-uuid',
                        'node' => 10,
                        'limits' => ['memory' => 8192, 'disk' => 51200],
                    ],
                ]],
                'meta' => ['pagination' => ['total_pages' => 1]],
            ]),
        ]);

        $this->artisan('zy4:sync-pterodactyl-capacity')->assertExitCode(0);

        $node = PterodactylNode::query()->where('pterodactyl_id', 10)->firstOrFail();
        $this->assertSame(0, $node->external_used_memory_mb);
        $this->assertSame(0, $node->external_used_disk_mb);
    }

    public function test_unlimited_external_server_limits_reserve_the_entire_node_capacity(): void
    {
        PterodactylNode::create([
            'pterodactyl_id' => 10,
            'name' => 'Singapore-01',
            'fqdn' => 'node1.example.test',
            'memory_mb' => 65536,
            'disk_mb' => 1000000,
            'is_available' => true,
        ]);
        Setting::put('pterodactyl_url', 'https://panel.example.test');
        Setting::put('pterodactyl_api_key', Crypt::encryptString('ptla_'.str_repeat('j', 40)));

        Http::fake([
            'panel.example.test/api/application/servers*' => Http::response([
                'data' => [[
                    'attributes' => [
                        'id' => 57,
                        'external_id' => 'unlimited-server-57',
                        'node' => 10,
                        'limits' => ['memory' => 0, 'disk' => 0],
                    ],
                ]],
                'meta' => ['pagination' => ['total_pages' => 1]],
            ]),
        ]);

        $this->artisan('zy4:sync-pterodactyl-capacity')->assertExitCode(0);

        $node = PterodactylNode::query()->where('pterodactyl_id', 10)->firstOrFail();
        $this->assertSame(65536, $node->external_used_memory_mb);
        $this->assertSame(1000000, $node->external_used_disk_mb);
    }

    public function test_node_sync_uses_remote_capacity_for_unlimited_servers_on_new_nodes(): void
    {
        Setting::put('pterodactyl_url', 'https://panel.example.test');
        Setting::put('pterodactyl_api_key', Crypt::encryptString('ptla_'.str_repeat('l', 40)));

        Http::fake([
            'panel.example.test/api/application/nodes*' => Http::response([
                'data' => [[
                    'attributes' => [
                        'id' => 10,
                        'name' => 'New Node',
                        'fqdn' => 'new-node.example.test',
                        'scheme' => 'https',
                        'memory' => 65536,
                        'disk' => 1000000,
                        'maintenance_mode' => false,
                    ],
                ]],
                'meta' => ['pagination' => ['total_pages' => 1]],
            ]),
            'panel.example.test/api/application/servers*' => Http::response([
                'data' => [[
                    'attributes' => [
                        'id' => 58,
                        'external_id' => 'unlimited-server-58',
                        'node' => 10,
                        'limits' => ['memory' => 0, 'disk' => 0],
                    ],
                ]],
                'meta' => ['pagination' => ['total_pages' => 1]],
            ]),
        ]);

        $this->actingAs($this->admin())
            ->post('http://account.zy4.test/admin/pterodactyl/sync-nodes')
            ->assertRedirect()
            ->assertSessionHas('status');

        $node = PterodactylNode::query()->where('pterodactyl_id', 10)->firstOrFail();
        $this->assertSame(65536, $node->external_used_memory_mb);
        $this->assertSame(1000000, $node->external_used_disk_mb);
    }

}

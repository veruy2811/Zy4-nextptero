<?php

namespace Tests\Feature;

use App\Models\PterodactylAllocation;
use App\Models\PterodactylNode;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PterodactylAllocationSyncTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::create([
            'name' => 'Allocation Admin',
            'email' => 'allocation-admin@example.test',
            'password' => 'password',
        ]);
        $user->forceFill(['is_admin' => true, 'email_verified_at' => now()])->save();

        return $user;
    }

    private function connection(): void
    {
        Setting::put('pterodactyl_url', 'https://panel.example.test');
        Setting::put('pterodactyl_api_key', Crypt::encryptString('ptla_'.str_repeat('z', 40)));
        PterodactylNode::create([
            'pterodactyl_id' => 10,
            'name' => 'Node One',
            'fqdn' => 'node1.example.test',
            'memory_mb' => 65536,
            'disk_mb' => 100000,
            'is_available' => true,
        ]);
    }

    public function test_admin_can_sync_allocations_for_each_available_node(): void
    {
        $this->connection();
        Http::fake([
            'panel.example.test/api/application/nodes/10/allocations*' => Http::response([
                'data' => [
                    ['attributes' => ['id' => 301, 'ip' => '192.0.2.10', 'alias' => null, 'port' => 25565, 'assigned' => false]],
                    ['attributes' => ['id' => 302, 'ip' => '192.0.2.10', 'alias' => 'Game port', 'port' => 25566, 'assigned' => true]],
                ],
                'meta' => ['pagination' => ['total_pages' => 1]],
            ]),
        ]);

        $this->actingAs($this->admin())
            ->post('http://account.zy4.test/admin/pterodactyl/sync-allocations')
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('pterodactyl_allocations', [
            'pterodactyl_id' => 301,
            'node_pterodactyl_id' => 10,
            'port' => 25565,
            'is_assigned' => false,
            'is_available' => true,
        ]);
        $this->assertDatabaseHas('pterodactyl_allocations', [
            'pterodactyl_id' => 302,
            'is_assigned' => true,
        ]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'pterodactyl.allocations.synced']);
    }

    public function test_failed_allocation_sync_keeps_previous_catalog(): void
    {
        $this->connection();
        PterodactylAllocation::create([
            'pterodactyl_id' => 999,
            'node_pterodactyl_id' => 10,
            'ip' => '192.0.2.10',
            'port' => 25599,
            'is_assigned' => false,
            'is_available' => true,
        ]);
        Http::fake([
            'panel.example.test/api/application/nodes/10/allocations*' => Http::response(['errors' => [['detail' => 'Unauthorized']]], 401),
        ]);

        $this->actingAs($this->admin())
            ->post('http://account.zy4.test/admin/pterodactyl/sync-allocations')
            ->assertRedirect()
            ->assertSessionHasErrors('allocations');

        $this->assertDatabaseHas('pterodactyl_allocations', [
            'pterodactyl_id' => 999,
            'is_available' => true,
        ]);
    }
}

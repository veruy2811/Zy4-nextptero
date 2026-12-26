<?php

namespace Tests\Feature;

use App\Models\PterodactylNode;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PterodactylNodePolicyTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::create([
            'name' => 'Node Admin',
            'email' => 'node-admin@example.test',
            'password' => 'password',
        ]);
        $user->forceFill(['is_admin' => true, 'email_verified_at' => now()])->save();

        return $user;
    }

    public function test_admin_can_limit_a_product_to_selected_synced_nodes(): void
    {
        PterodactylNode::create([
            'pterodactyl_id' => 12,
            'name' => 'Singapore-01',
            'fqdn' => 'node1.example.test',
            'scheme' => 'https',
            'memory_mb' => 65536,
            'disk_mb' => 1000000,
            'is_available' => true,
        ]);

        $this->actingAs($this->admin())
            ->post('http://account.zy4.test/admin/products', [
                'name' => 'Game Hosting',
                'slug' => 'game-hosting',
                'price' => 15000,
                'billing_period' => 'monthly',
                'ram_mb' => 2048,
                'disk_mb' => 20480,
                'cpu_percent' => 200,
                'io_weight' => 500,
                'backup_limit' => 1,
                'database_limit' => 1,
                'allocation_limit' => 1,
                'allowed_node_ids' => [12],
                'sort_order' => 0,
                'is_active' => '1',
            ])->assertRedirect();

        $this->assertDatabaseHas('products', ['slug' => 'game-hosting']);
        $this->assertSame([12], Product::query()->where('slug', 'game-hosting')->firstOrFail()->allowed_node_ids);
    }

    public function test_admin_can_update_node_selection_priority(): void
    {
        PterodactylNode::create([
            'pterodactyl_id' => 21,
            'name' => 'Priority Node',
            'fqdn' => 'priority.example.test',
            'priority' => 100,
            'is_available' => true,
        ]);

        $this->actingAs($this->admin())
            ->post('http://account.zy4.test/admin/pterodactyl/node-priorities', [
                'priorities' => [21 => 900],
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('pterodactyl_nodes', [
            'pterodactyl_id' => 21,
            'priority' => 900,
        ]);
    }

    public function test_admin_cannot_assign_a_node_that_has_not_been_synced(): void
    {
        $this->actingAs($this->admin())
            ->post('http://account.zy4.test/admin/products', [
                'name' => 'Invalid Node Product',
                'slug' => 'invalid-node-product',
                'price' => 15000,
                'billing_period' => 'monthly',
                'ram_mb' => 2048,
                'disk_mb' => 20480,
                'cpu_percent' => 200,
                'io_weight' => 500,
                'backup_limit' => 1,
                'database_limit' => 1,
                'allocation_limit' => 1,
                'allowed_node_ids' => [999],
                'sort_order' => 0,
                'is_active' => '1',
            ])->assertSessionHasErrors('allowed_node_ids.0');

        $this->assertDatabaseMissing('products', ['slug' => 'invalid-node-product']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\PterodactylEgg;
use App\Models\PterodactylNode;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminProductConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_edit_form_loads_synced_eggs_and_available_nodes(): void
    {
        $admin = User::create([
            'name' => 'Product Admin',
            'email' => 'product-admin@example.test',
            'password' => 'password',
        ]);
        $admin->forceFill(['is_admin' => true, 'email_verified_at' => now()])->save();

        PterodactylEgg::create([
            'pterodactyl_id' => 41,
            'nest_id' => 4,
            'nest_name' => 'Minecraft',
            'uuid' => 'paper-egg-uuid',
            'name' => 'Paper 1.21',
            'is_available' => true,
        ]);
        PterodactylNode::create([
            'pterodactyl_id' => 11,
            'name' => 'Node Singapore',
            'fqdn' => 'node-sg.example.test',
            'memory_mb' => 65536,
            'disk_mb' => 100000,
            'is_available' => true,
            'maintenance_mode' => false,
        ]);
        $product = Product::create([
            'name' => 'Minecraft Package',
            'slug' => 'minecraft-package',
            'price' => 15000,
            'billing_period' => 'monthly',
            'ram_mb' => 2048,
            'disk_mb' => 10240,
            'cpu_percent' => 200,
            'io_weight' => 500,
            'backup_limit' => 1,
            'database_limit' => 1,
            'allocation_limit' => 1,
            'egg_uuid' => 'paper-egg-uuid',
            'allowed_node_ids' => [11],
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->actingAs($admin)
            ->get('http://account.zy4.test/admin/products/'.$product->id.'/edit')
            ->assertOk()
            ->assertSee('Paper 1.21')
            ->assertSee('Node Singapore')
            ->assertSee('paper-egg-uuid');
    }
}

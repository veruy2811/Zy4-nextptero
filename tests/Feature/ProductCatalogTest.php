<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function user(bool $admin = false): User
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => ($admin ? 'admin' : 'customer').'-'.uniqid().'@example.test',
            'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $user->forceFill(['is_admin' => $admin])->save();

        return $user;
    }

    private function product(array $overrides = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Minecraft Basic',
            'slug' => 'minecraft-basic-'.uniqid(),
            'description' => 'Paket testing',
            'price' => 15000,
            'billing_period' => 'monthly',
            'ram_mb' => 1024,
            'disk_mb' => 10240,
            'cpu_percent' => 100,
            'io_weight' => 500,
            'backup_limit' => 1,
            'database_limit' => 1,
            'allocation_limit' => 1,
            'is_active' => true,
            'sort_order' => 0,
        ], $overrides));
    }

    public function test_catalog_only_displays_active_products_with_stock(): void
    {
        $visible = $this->product();
        $this->product(['name' => 'Hidden inactive package', 'slug' => 'hidden-inactive', 'is_active' => false]);
        $this->product(['name' => 'Sold out package', 'slug' => 'sold-out', 'stock' => 0]);

        $this->get('http://zy4.test/products')
            ->assertOk()
            ->assertSee($visible->name)
            ->assertDontSee('Hidden inactive package')
            ->assertDontSee('Sold out package');
    }

    public function test_customer_cannot_open_admin_product_management(): void
    {
        $this->actingAs($this->user())
            ->get('http://panel.zy4.test/admin/products')
            ->assertForbidden();
    }

    public function test_admin_can_create_a_product(): void
    {
        $this->actingAs($this->user(true))
            ->post('http://panel.zy4.test/admin/products', [
                'name' => 'Discord Premium',
                'slug' => 'discord-premium',
                'description' => 'Discord bot hosting',
                'price' => 25000,
                'billing_period' => 'monthly',
                'ram_mb' => 2048,
                'disk_mb' => 20480,
                'cpu_percent' => 200,
                'io_weight' => 500,
                'backup_limit' => 2,
                'database_limit' => 2,
                'allocation_limit' => 1,
                'environment_json' => '{"TOKEN":"change-me"}',
                'feature_flags_json' => '{"backups":true}',
                'sort_order' => 1,
                'is_active' => '1',
            ])->assertRedirect();

        $this->assertDatabaseHas('products', [
            'slug' => 'discord-premium',
            'price' => 25000,
            'is_active' => true,
        ]);
    }
}

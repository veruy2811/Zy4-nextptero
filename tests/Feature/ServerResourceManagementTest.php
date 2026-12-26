<?php

namespace Tests\Feature;

use App\Models\HostingOrder;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ServerResourceManagementTest extends TestCase
{
    use RefreshDatabase;

    private function order(int $backupLimit = 1, int $databaseLimit = 1): array
    {
        $user = User::create([
            'name' => 'Resource Customer',
            'email' => 'resource-customer@example.test',
            'password' => 'password',
        ]);
        $user->forceFill([
            'email_verified_at' => now(),
            'pterodactyl_client_api_key' => 'ptlc_'.str_repeat('g', 40),
        ])->save();

        $product = Product::create([
            'name' => 'Resource Package',
            'slug' => 'resource-package',
            'price' => 12000,
            'billing_period' => 'monthly',
            'ram_mb' => 1024,
            'disk_mb' => 1024,
            'cpu_percent' => 100,
            'io_weight' => 500,
            'backup_limit' => $backupLimit,
            'database_limit' => $databaseLimit,
            'allocation_limit' => 1,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $order = HostingOrder::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'product_id' => $product->id,
            'server_name' => 'Resource Test',
            'amount' => 12000,
            'billing_period' => 'monthly',
            'status' => 'active',
            'pterodactyl_server_id' => 92,
            'server_identifier' => 'server92',
            'expires_at' => now()->addMonth(),
        ]);

        Setting::put('pterodactyl_url', 'https://panel.example.test');

        return [$user, $order];
    }

    public function test_customer_can_create_backup_within_package_limit(): void
    {
        [$user, $order] = $this->order(1, 0);
        Http::fake([
            'panel.example.test/api/client/servers/server92/backups' => Http::sequence()
                ->push(['data' => []])
                ->push(['attributes' => ['uuid' => 'backup-123', 'name' => 'Before update']], 200),
        ]);

        $this->actingAs($user)
            ->post('http://account.zy4.test/servers/'.$order->id.'/backups', ['name' => 'Before update'])
            ->assertRedirect()
            ->assertSessionHas('status');
    }

    public function test_customer_cannot_exceed_database_limit(): void
    {
        [$user, $order] = $this->order(0, 1);
        Http::fake(function ($request) {
            if ($request->method() === 'GET') {
                return Http::response(['data' => [['attributes' => ['id' => 'db-old', 'name' => 'old_database']]]]);
            }
            return Http::response(['errors' => [['detail' => 'Should not create beyond limit']]], 500);
        });

        $this->actingAs($user)
            ->post('http://account.zy4.test/servers/'.$order->id.'/databases', [
                'database' => 'new_database',
                'remote' => '%',
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('database');
    }

    public function test_database_creation_displays_new_credentials_once(): void
    {
        [$user, $order] = $this->order(0, 1);
        Http::fake(function ($request) {
            if ($request->method() === 'GET') {
                return Http::response(['data' => []]);
            }
            return Http::response(['attributes' => [
                'id' => 'db-new',
                'name' => 's1_game',
                'username' => 'u1_game',
                'host' => ['address' => '127.0.0.1', 'port' => 3306],
                'relationships' => ['password' => ['attributes' => ['password' => 'one-time-secret']]],
            ]], 200);
        });

        $this->actingAs($user)
            ->post('http://account.zy4.test/servers/'.$order->id.'/databases', [
                'database' => 'game_db',
                'remote' => '%',
            ])
            ->assertRedirect()
            ->assertSessionHas('new_database_credentials.password', 'one-time-secret');
    }
}

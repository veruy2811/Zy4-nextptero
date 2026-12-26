<?php

namespace Tests\Feature;

use App\Models\HostingOrder;
use App\Models\Product;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class QueuedOrderCancellationTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = User::create(['name' => 'Queue Customer', 'email' => 'queue-customer@example.test', 'password' => 'password']);
        $user->forceFill(['email_verified_at' => now()])->save();
        app(WalletService::class)->credit($user, 15000, 'queue-cancel-fixture', 'Fixture wallet');

        $product = Product::create([
            'name' => 'Queue Package',
            'slug' => 'queue-package',
            'price' => 15000,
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

        $order = HostingOrder::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'product_id' => $product->id,
            'server_name' => 'Queued Server',
            'amount' => 15000,
            'billing_period' => 'monthly',
            'status' => 'queued',
            'product_snapshot' => ['name' => 'Queue Package', 'allowed_node_ids' => [10]],
        ]);

        app(WalletService::class)->debit($user, 15000, 'queue-cancel-purchase', 'Queued purchase');

        return [$user, $product, $order];
    }

    public function test_customer_can_cancel_queued_order_and_receive_idempotent_refund(): void
    {
        [$user, $product, $order] = $this->fixture();

        $this->actingAs($user)
            ->post('http://account.zy4.test/orders/'.$order->id.'/cancel')
            ->assertRedirect('http://account.zy4.test/orders/'.$order->id)
            ->assertSessionHas('status');

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 15000]);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 1]);
        $this->assertDatabaseHas('wallet_transactions', [
            'idempotency_key' => 'hosting-order-cancel-refund-'.$order->uuid,
            'amount' => 15000,
        ]);
    }

    public function test_customer_cannot_cancel_another_users_queued_order(): void
    {
        [$owner, $product, $order] = $this->fixture();
        $other = User::create(['name' => 'Other', 'email' => 'queue-other@example.test', 'password' => 'password']);
        $other->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($other)
            ->post('http://account.zy4.test/orders/'.$order->id.'/cancel')
            ->assertNotFound();

        $this->assertSame('queued', $order->fresh()->status);
        $this->assertDatabaseHas('wallets', ['user_id' => $owner->id, 'balance' => 0]);
    }
}

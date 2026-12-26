<?php

namespace Tests\Feature;

use App\Models\HostingOrder;
use App\Models\HostingOrderRenewal;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\HostingRenewalService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class HostingRenewalTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $status = 'active'): array
    {
        $user = User::create([
            'name' => 'Renewal Customer',
            'email' => 'renewal-customer@example.test',
            'password' => 'password',
        ]);
        app(WalletService::class)->credit($user, 50000, 'renewal-fixture-credit', 'Test funding');

        $product = Product::create([
            'name' => 'Monthly Hosting',
            'slug' => 'monthly-hosting',
            'price' => 15000,
            'billing_period' => 'monthly',
            'ram_mb' => 1024,
            'disk_mb' => 10240,
            'cpu_percent' => 100,
            'io_weight' => 500,
            'backup_limit' => 0,
            'database_limit' => 0,
            'allocation_limit' => 1,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $order = HostingOrder::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'product_id' => $product->id,
            'server_name' => 'Renew Me',
            'amount' => 15000,
            'billing_period' => 'monthly',
            'status' => $status,
            'pterodactyl_server_id' => 800,
            'server_identifier' => 'srv800',
            'expires_at' => now()->addDays(2),
        ]);

        Setting::put('pterodactyl_url', 'https://panel.example.test');
        Setting::put('pterodactyl_api_key', Crypt::encryptString('ptla_'.str_repeat('r', 40)));

        return [$user, $order];
    }

    public function test_active_server_renewal_charges_wallet_once_and_extends_expiry(): void
    {
        [$user, $order] = $this->fixture();
        $oldExpiry = $order->expires_at->copy();
        $key = (string) Str::uuid();

        $renewal = app(HostingRenewalService::class)->renew($user, $order, $key);
        $retry = app(HostingRenewalService::class)->renew($user, $order, $key);

        $this->assertSame($renewal->id, $retry->id);
        $this->assertSame('paid', $renewal->status);
        $this->assertTrue($renewal->new_expires_at->greaterThan($oldExpiry));
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 35000]);
        $this->assertDatabaseCount('hosting_order_renewals', 1);
        $this->assertSame('active', $order->fresh()->status);
    }

    public function test_suspended_server_is_unsuspended_after_successful_renewal(): void
    {
        [$user, $order] = $this->fixture('suspended');
        Http::fake([
            'panel.example.test/api/application/servers/800/unsuspend' => Http::response([], 204),
        ]);

        $renewal = app(HostingRenewalService::class)->renew($user, $order, (string) Str::uuid());

        $this->assertSame('paid', $renewal->status);
        $this->assertSame('active', $order->fresh()->status);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 35000]);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/servers/800/unsuspend'));
    }

    public function test_failed_unsuspend_refunds_renewal_and_restores_expiry(): void
    {
        [$user, $order] = $this->fixture('suspended');
        $oldExpiry = $order->expires_at->copy();
        Http::fake([
            'panel.example.test/api/application/servers/800/unsuspend' => Http::response(['errors' => [['detail' => 'Invalid unsuspend request']]], 422),
        ]);

        try {
            app(HostingRenewalService::class)->renew($user, $order, (string) Str::uuid());
            $this->fail('Expected unsuspend to fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('renewal', $exception->errors());
        }

        $renewal = HostingOrderRenewal::query()->firstOrFail();
        $this->assertSame('failed', $renewal->status);
        $this->assertSame('suspended', $order->fresh()->status);
        $this->assertEquals($oldExpiry->timestamp, $order->fresh()->expires_at->timestamp);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 50000]);
    }

    public function test_renewal_uses_the_price_locked_on_the_order(): void
    {
        [$user, $order] = $this->fixture();
        $order->product->update(['price' => 30000]);

        $renewal = app(HostingRenewalService::class)->renew($user, $order, (string) Str::uuid());

        $this->assertSame(15000, $renewal->amount);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 35000]);
    }


    public function test_ambiguous_unsuspend_keeps_debit_until_scheduled_recovery_confirms_result(): void
    {
        [$user, $order] = $this->fixture('suspended');
        $oldExpiry = $order->expires_at->copy();
        Http::fake([
            'panel.example.test/api/application/servers/800/unsuspend' => Http::sequence()
                ->push(['errors' => [['detail' => 'Upstream timeout after processing']]], 503)
                ->push([], 204),
        ]);

        try {
            app(HostingRenewalService::class)->renew($user, $order, (string) Str::uuid());
            $this->fail('Expected ambiguous unsuspend result to require reconciliation.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Saldo tetap ditahan', $exception->errors()['renewal'][0]);
        }

        $renewal = HostingOrderRenewal::query()->firstOrFail();
        $this->assertSame('processing', $renewal->status);
        $this->assertSame('suspended', $order->fresh()->status);
        $this->assertTrue($order->fresh()->expires_at->greaterThan($oldExpiry));
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 35000]);

        $recovered = app(HostingRenewalService::class)->recoverPending();

        $this->assertSame(1, $recovered);
        $this->assertSame('paid', $renewal->fresh()->status);
        $this->assertSame('active', $order->fresh()->status);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 35000]);
    }


    public function test_recovery_never_refunds_after_a_prior_ambiguous_unsuspend_result(): void
    {
        [$user, $order] = $this->fixture('suspended');
        Http::fake([
            'panel.example.test/api/application/servers/800/unsuspend' => Http::sequence()
                ->push(['errors' => [['detail' => 'Upstream timeout after processing']]], 503)
                ->push(['errors' => [['detail' => 'Retry rejected']]], 422),
        ]);

        try {
            app(HostingRenewalService::class)->renew($user, $order, (string) Str::uuid());
            $this->fail('Expected ambiguous unsuspend result to require reconciliation.');
        } catch (ValidationException) {
            // The debit remains reserved until the remote state can be verified.
        }

        $this->assertSame(0, app(HostingRenewalService::class)->recoverPending());
        $renewal = HostingOrderRenewal::query()->firstOrFail();

        $this->assertSame('processing', $renewal->status);
        $this->assertSame('suspended', $order->fresh()->status);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 35000]);
    }


    public function test_scheduled_renewal_recovery_command_is_registered(): void
    {
        $this->artisan('zy4:recover-renewals')
            ->expectsOutput('0 renewal berhasil direkonsiliasi.')
            ->assertExitCode(0);
    }


    public function test_customer_cannot_create_a_second_renewal_while_reconciliation_is_pending(): void
    {
        [$user, $order] = $this->fixture('suspended');
        Http::fake([
            'panel.example.test/api/application/servers/800/unsuspend' => Http::response(['errors' => [['detail' => 'Upstream timeout']]], 503),
        ]);

        try {
            app(HostingRenewalService::class)->renew($user, $order, (string) Str::uuid());
            $this->fail('Expected ambiguous unsuspend result to require reconciliation.');
        } catch (ValidationException) {
            // Expected: the initial renewal remains reserved.
        }

        try {
            app(HostingRenewalService::class)->renew($user, $order, (string) Str::uuid());
            $this->fail('A second renewal must not be created while the first is pending.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('masih diproses', $exception->errors()['renewal'][0]);
        }

        $this->assertDatabaseCount('hosting_order_renewals', 1);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 35000]);
    }


    public function test_idempotency_key_cannot_be_reused_for_another_order_of_the_same_user(): void
    {
        [$user, $order] = $this->fixture();
        $otherOrder = HostingOrder::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'product_id' => $order->product_id,
            'server_name' => 'Second Server',
            'amount' => 15000,
            'billing_period' => 'monthly',
            'status' => 'active',
            'pterodactyl_server_id' => 801,
            'server_identifier' => 'srv801',
            'expires_at' => now()->addDays(2),
        ]);
        $key = (string) Str::uuid();

        app(HostingRenewalService::class)->renew($user, $order, $key);

        try {
            app(HostingRenewalService::class)->renew($user, $otherOrder, $key);
            $this->fail('An idempotency key must not be reused for another order.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('renewal', $exception->errors());
        }

        $this->assertDatabaseCount('hosting_order_renewals', 1);
        $this->assertDatabaseHas('wallets', ['user_id' => $user->id, 'balance' => 35000]);
        $this->assertSame('active', $otherOrder->fresh()->status);
    }

}

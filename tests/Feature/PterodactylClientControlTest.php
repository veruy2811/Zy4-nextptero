<?php

namespace Tests\Feature;

use App\Models\HostingOrder;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class PterodactylClientControlTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): User
    {
        $user = User::create([
            'name' => 'Client API Customer',
            'email' => 'client-api@example.test',
            'password' => 'password',
        ]);
        $user->forceFill([
            'email_verified_at' => now(),
            'pterodactyl_client_api_key' => 'ptlc_'.str_repeat('a', 40),
        ])->save();

        return $user;
    }

    private function order(User $user): HostingOrder
    {
        $product = Product::create([
            'name' => 'Control Test',
            'slug' => 'control-test',
            'price' => 10000,
            'billing_period' => 'monthly',
            'ram_mb' => 1024,
            'disk_mb' => 1024,
            'cpu_percent' => 100,
            'io_weight' => 500,
            'backup_limit' => 0,
            'database_limit' => 0,
            'allocation_limit' => 1,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        return HostingOrder::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'product_id' => $product->id,
            'server_name' => 'Test Server',
            'amount' => 10000,
            'billing_period' => 'monthly',
            'status' => 'active',
            'pterodactyl_server_id' => 90,
            'server_identifier' => 'server90',
            'expires_at' => now()->addMonth(),
        ]);
    }

    public function test_customer_can_save_client_api_key_only_when_account_email_matches(): void
    {
        $user = $this->customer();
        Setting::put('pterodactyl_url', 'https://panel.example.test');
        Http::fake([
            'panel.example.test/api/client/account' => Http::response([
                'attributes' => ['email' => $user->email],
            ]),
        ]);

        $key = 'ptlc_'.str_repeat('b', 40);
        $this->actingAs($user)
            ->put('http://account.zy4.test/settings/pterodactyl-client', ['client_api_key' => $key])
            ->assertRedirect()
            ->assertSessionHas('status');

        $stored = User::query()->findOrFail($user->id);
        $this->assertSame($key, $stored->pterodactyl_client_api_key);
        $this->assertNotSame($key, DB::table('users')->where('id', $user->id)->value('pterodactyl_client_api_key'));
    }

    public function test_customer_can_send_power_action_for_owned_server(): void
    {
        $user = $this->customer();
        $order = $this->order($user);
        Setting::put('pterodactyl_url', 'https://panel.example.test');
        Http::fake([
            'panel.example.test/api/client/servers/server90/power' => Http::response([], 204),
        ]);

        $this->actingAs($user)
            ->post('http://account.zy4.test/servers/'.$order->id.'/power', ['signal' => 'restart'])
            ->assertRedirect()
            ->assertSessionHas('status');

        Http::assertSent(fn ($request) =>
            $request->method() === 'POST'
            && str_ends_with($request->url(), '/servers/server90/power')
            && $request['signal'] === 'restart'
        );
    }

    public function test_customer_cannot_control_another_users_server(): void
    {
        $owner = $this->customer();
        $other = User::create([
            'name' => 'Other Customer',
            'email' => 'other-client-api@example.test',
            'password' => 'password',
        ]);
        $other->forceFill(['email_verified_at' => now()])->save();
        $order = $this->order($owner);

        $this->actingAs($other)
            ->post('http://account.zy4.test/servers/'.$order->id.'/power', ['signal' => 'start'])
            ->assertNotFound();
    }

    public function test_client_api_key_validation_does_not_expose_remote_api_errors(): void
    {
        $user = $this->customer();
        Setting::put('pterodactyl_url', 'https://panel.example.test');
        Http::fake([
            'panel.example.test/api/client/account' => Http::response([
                'errors' => [['detail' => 'REMOTE_INTERNAL_SECRET']],
            ], 500),
        ]);

        $this->actingAs($user)
            ->from('http://account.zy4.test/settings/pterodactyl-client')
            ->put('http://account.zy4.test/settings/pterodactyl-client', [
                'client_api_key' => 'ptlc_'.str_repeat('c', 40),
            ])
            ->assertRedirect('http://account.zy4.test/settings/pterodactyl-client')
            ->assertSessionHasErrors(['client_api_key']);

        $this->assertStringNotContainsString(
            'REMOTE_INTERNAL_SECRET',
            session()->get('errors')->first('client_api_key')
        );
        $this->assertSame('ptlc_'.str_repeat('a', 40), User::query()->findOrFail($user->id)->pterodactyl_client_api_key);
    }


    public function test_client_api_key_is_not_forwarded_through_upstream_redirects(): void
    {
        $user = $this->customer();
        Setting::put('pterodactyl_url', 'https://panel.example.test');
        $requestedUrls = [];
        Http::fake(function ($request) use (&$requestedUrls) {
            $requestedUrls[] = $request->url();

            return Http::response('', 302, [
                'Location' => 'https://attacker.example.test/collect',
            ]);
        });

        $this->actingAs($user)
            ->from('http://account.zy4.test/settings/pterodactyl-client')
            ->put('http://account.zy4.test/settings/pterodactyl-client', [
                'client_api_key' => 'ptlc_'.str_repeat('d', 40),
            ])
            ->assertSessionHasErrors(['client_api_key']);

        $this->assertCount(1, $requestedUrls);
        $this->assertSame('https://panel.example.test/api/client/account', $requestedUrls[0]);
    }

}

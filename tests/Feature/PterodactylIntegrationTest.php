<?php

namespace Tests\Feature;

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
}

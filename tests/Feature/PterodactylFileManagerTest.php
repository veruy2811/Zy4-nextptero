<?php

namespace Tests\Feature;

use App\Models\HostingOrder;
use App\Models\Product;
use App\Models\PterodactylNode;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class PterodactylFileManagerTest extends TestCase
{
    use RefreshDatabase;

    private function order(): array
    {
        $user = User::create([
            'name' => 'File Customer',
            'email' => 'file-customer@example.test',
            'password' => 'password',
        ]);
        $user->forceFill([
            'email_verified_at' => now(),
            'pterodactyl_client_api_key' => 'ptlc_'.str_repeat('f', 40),
        ])->save();

        $product = Product::create([
            'name' => 'Files Package',
            'slug' => 'files-package',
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

        $order = HostingOrder::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'product_id' => $product->id,
            'server_name' => 'File Test',
            'amount' => 10000,
            'billing_period' => 'monthly',
            'status' => 'active',
            'pterodactyl_server_id' => 91,
            'server_identifier' => 'server91',
            'expires_at' => now()->addMonth(),
        ]);

        Setting::put('pterodactyl_url', 'https://panel.example.test');
        PterodactylNode::create(['pterodactyl_id' => 91, 'name' => 'Test Node', 'fqdn' => 'node.example.test', 'memory_mb' => 65536, 'disk_mb' => 100000, 'is_available' => true]);

        return [$user, $order];
    }

    public function test_customer_can_list_server_files_through_client_api(): void
    {
        [$user, $order] = $this->order();
        Http::fake([
            'panel.example.test/api/client/servers/server91/files/list*' => Http::response([
                'data' => [[
                    'attributes' => [
                        'name' => 'server.properties',
                        'is_file' => true,
                        'is_editable' => true,
                        'size' => 512,
                    ],
                ]],
            ]),
        ]);

        $this->actingAs($user)
            ->get('http://account.zy4.test/servers/'.$order->id.'/files?directory=%2F')
            ->assertOk()
            ->assertSee('server.properties')
            ->assertSee('File manager');
    }

    public function test_customer_can_open_editable_file_contents(): void
    {
        [$user, $order] = $this->order();
        Http::fake([
            'panel.example.test/api/client/servers/server91/files/contents*' => Http::response('motd=Welcome to ZY4'),
        ]);

        $this->actingAs($user)
            ->get('http://account.zy4.test/servers/'.$order->id.'/files/edit?file=%2Fserver.properties')
            ->assertOk()
            ->assertSee('motd=Welcome to ZY4')
            ->assertSee('server.properties');
    }

    public function test_file_manager_rejects_double_encoded_path_traversal(): void
    {
        [$user, $order] = $this->order();
        $this->actingAs($user)
            ->get('http://account.zy4.test/servers/'.$order->id.'/files?directory=%252e%252e%252fetc')
            ->assertUnprocessable();
    }

    public function test_file_manager_rejects_path_traversal(): void
    {
        [$user, $order] = $this->order();

        $this->actingAs($user)
            ->get('http://account.zy4.test/servers/'.$order->id.'/files?directory=%2F..%2Fetc')
            ->assertStatus(422);
    }

    public function test_customer_can_upload_file_using_signed_wings_url(): void
    {
        [$user, $order] = $this->order();
        Http::fake(function ($request) {
            if ($request->method() === 'GET' && str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/files/upload')) {
                return Http::response(['attributes' => ['url' => 'https://node.example.test/upload/file?token=signed-token']]);
            }
            if ($request->method() === 'POST' && str_starts_with($request->url(), 'https://node.example.test/upload/file')) {
                return Http::response([], 204);
            }
            return Http::response([], 500);
        });

        $file = UploadedFile::fake()->createWithContent('config.yml', "motd: ZY4\\n");
        $this->actingAs($user)
            ->post('http://account.zy4.test/servers/'.$order->id.'/files/upload', [
                'directory' => '/plugins',
                'file' => $file,
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        Http::assertSent(fn ($request) =>
            $request->method() === 'POST'
            && str_starts_with($request->url(), 'https://node.example.test/upload/file')
        );
    }

    public function test_file_manager_rejects_paths_with_more_than_ten_encoding_layers(): void
    {
        [$user, $order] = $this->order();
        $path = '../etc';
        for ($attempt = 0; $attempt < 12; $attempt++) {
            $path = rawurlencode($path);
        }

        $this->actingAs($user)
            ->get('http://account.zy4.test/servers/'.$order->id.'/files?directory='.$path)
            ->assertUnprocessable();
    }

    public function test_file_download_rejects_unencrypted_wings_urls(): void
    {
        [$user, $order] = $this->order();
        Http::fake([
            'panel.example.test/api/client/servers/server91/files/download*' => Http::response([
                'attributes' => ['url' => 'http://node.example.test/download/file?token=signed-token'],
            ]),
        ]);

        $this->actingAs($user)
            ->get('http://account.zy4.test/servers/'.$order->id.'/files/download?file=%2Fserver.properties')
            ->assertStatus(500);

        Http::assertNotSent(fn ($request) => str_starts_with($request->url(), 'http://node.example.test/'));
    }


    public function test_file_upload_rejects_wings_redirect_instead_of_reporting_success(): void
    {
        [$user, $order] = $this->order();
        $requestedUrls = [];
        Http::fake(function ($request) use (&$requestedUrls) {
            $requestedUrls[] = $request->url();
            if ($request->method() === 'GET' && str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/files/upload')) {
                return Http::response(['attributes' => ['url' => 'https://node.example.test/upload/file?token=signed-token']]);
            }
            if ($request->method() === 'POST' && str_starts_with($request->url(), 'https://node.example.test/upload/file')) {
                return Http::response('', 302, ['Location' => 'https://attacker.example.test/collect']);
            }

            return Http::response([], 500);
        });

        $file = UploadedFile::fake()->createWithContent('config.yml', "motd: ZY4\\n");
        $this->actingAs($user)
            ->post('http://account.zy4.test/servers/'.$order->id.'/files/upload', [
                'directory' => '/plugins',
                'file' => $file,
            ])
            ->assertStatus(500)
            ->assertSessionMissing('status');

        $this->assertCount(2, $requestedUrls);
        $this->assertStringStartsWith('https://node.example.test/upload/file', $requestedUrls[1]);
    }

}

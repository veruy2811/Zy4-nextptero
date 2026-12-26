<?php

namespace App\Services;

use App\Models\HostingOrder;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PterodactylClientApi
{
    private function request(User $user): PendingRequest
    {
        $baseUrl = Setting::value('pterodactyl_url');
        $key = $user->pterodactyl_client_api_key;

        if (! filled($baseUrl) || ! filled($key)) {
            throw new RuntimeException('Client API key Pterodactyl belum dihubungkan pada akun Anda.');
        }

        return Http::baseUrl(rtrim($baseUrl, '/').'/api/client/')
            ->acceptJson()
            ->withToken($key)
            ->timeout(15)
            ->connectTimeout(5);
    }

    public function testConnection(User $user, string $key): array
    {
        $baseUrl = Setting::value('pterodactyl_url');
        if (! filled($baseUrl)) {
            throw new RuntimeException('Admin belum mengatur URL panel Pterodactyl.');
        }

        $payload = Http::baseUrl(rtrim($baseUrl, '/').'/api/client/')
            ->acceptJson()
            ->withToken($key)
            ->timeout(15)
            ->connectTimeout(5)
            ->get('account')
            ->throw()
            ->json('attributes');

        if (! is_array($payload) || strcasecmp((string) ($payload['email'] ?? ''), $user->email) !== 0) {
            throw new RuntimeException('Client API key harus berasal dari akun Pterodactyl dengan email yang sama.');
        }

        return $payload;
    }

    public function power(User $user, HostingOrder $order, string $signal): void
    {
        $this->ownedOrder($user, $order);
        if (! in_array($signal, ['start', 'stop', 'restart', 'kill'], true)) {
            throw new RuntimeException('Power signal tidak valid.');
        }

        $this->request($user)->post('servers/'.$order->server_identifier.'/power', [
            'signal' => $signal,
        ])->throw();
    }

    public function resources(User $user, HostingOrder $order): array
    {
        $this->ownedOrder($user, $order);

        return $this->request($user)
            ->get('servers/'.$order->server_identifier.'/resources')
            ->throw()
            ->json('attributes', []);
    }

    public function websocket(User $user, HostingOrder $order): array
    {
        $this->ownedOrder($user, $order);

        $data = $this->request($user)
            ->get('servers/'.$order->server_identifier.'/websocket')
            ->throw()
            ->json('data', []);

        if (empty($data['socket']) || empty($data['token'])) {
            throw new RuntimeException('Pterodactyl tidak mengembalikan kredensial console yang valid.');
        }

        return $data;
    }

    public function files(User $user, HostingOrder $order, string $directory = '/'): array
    {
        $this->ownedOrder($user, $order);
        return $this->request($user)->get('servers/'.$order->server_identifier.'/files/list', ['directory' => $directory])->throw()->json('data', []);
    }

    public function readFile(User $user, HostingOrder $order, string $path): string
    {
        $this->ownedOrder($user, $order);
        return $this->request($user)->get('servers/'.$order->server_identifier.'/files/contents', ['file' => $path])->throw()->body();
    }

    public function writeFile(User $user, HostingOrder $order, string $path, string $content): void
    {
        $this->ownedOrder($user, $order);
        $this->request($user)->withBody($content, 'text/plain')->post('servers/'.$order->server_identifier.'/files/write?file='.rawurlencode($path))->throw();
    }

    public function createFolder(User $user, HostingOrder $order, string $root, string $name): void
    {
        $this->ownedOrder($user, $order);
        $this->request($user)->post('servers/'.$order->server_identifier.'/files/create-folder', ['root' => $root, 'name' => $name])->throw();
    }

    public function deleteFiles(User $user, HostingOrder $order, string $root, array $files): void
    {
        $this->ownedOrder($user, $order);
        $this->request($user)->post('servers/'.$order->server_identifier.'/files/delete', ['root' => $root, 'files' => $files])->throw();
    }

    public function renameFiles(User $user, HostingOrder $order, string $root, string $from, string $to): void
    {
        $this->ownedOrder($user, $order);
        $this->request($user)->put('servers/'.$order->server_identifier.'/files/rename', [
            'root' => $root,
            'files' => [['from' => $from, 'to' => $to]],
        ])->throw();
    }

    public function downloadUrl(User $user, HostingOrder $order, string $path): string
    {
        $this->ownedOrder($user, $order);
        $url = $this->request($user)->get('servers/'.$order->server_identifier.'/files/download', ['file' => $path])->throw()->json('attributes.url');
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new RuntimeException('Pterodactyl tidak mengembalikan URL download HTTPS yang valid.');
        }
        return $url;
    }

    public function command(User $user, HostingOrder $order, string $command): void
    {
        $this->ownedOrder($user, $order);
        $this->request($user)->post('servers/'.$order->server_identifier.'/command', [
            'command' => $command,
        ])->throw();
    }

    private function ownedOrder(User $user, HostingOrder $order): void
    {
        if ($order->user_id !== $user->id || $order->status !== 'active' || ! filled($order->server_identifier)) {
            abort(404);
        }
    }
}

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

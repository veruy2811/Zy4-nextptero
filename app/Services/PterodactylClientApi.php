<?php

namespace App\Services;

use App\Models\HostingOrder;
use App\Models\Setting;
use App\Models\PterodactylNode;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PterodactylClientApi
{

    private function trustedWingsUrl(string $url): bool
    {
        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($scheme !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $nodeTrusted = PterodactylNode::query()->whereRaw('LOWER(fqdn) = ?', [$host])->exists();
        $panelHost = strtolower((string) parse_url((string) Setting::value('pterodactyl_url'), PHP_URL_HOST));

        return $nodeTrusted || ($panelHost !== '' && hash_equals($panelHost, $host));
    }

    private function request(User $user): PendingRequest
    {
        $baseUrl = Setting::value('pterodactyl_url');
        $key = $user->pterodactyl_client_api_key;

        if (! filled($baseUrl) || ! filled($key)) {
            throw new RuntimeException('Client API key Pterodactyl belum dihubungkan pada akun Anda.');
        }

        return Http::baseUrl(rtrim($baseUrl, '/').'/api/client/')
            ->withOptions(['allow_redirects' => false])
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
            ->withOptions(['allow_redirects' => false])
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

    public function serverDetails(User $user, HostingOrder $order): array
    {
        $this->ownedOrder($user, $order);

        return $this->request($user)
            ->get('servers/'.$order->server_identifier)
            ->throw()
            ->json('attributes', []);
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

    public function uploadFile(User $user, HostingOrder $order, \Illuminate\Http\UploadedFile $file, string $directory): void
    {
        $this->ownedOrder($user, $order);
        $url = $this->request($user)
            ->get('servers/'.$order->server_identifier.'/files/upload', ['directory' => $directory])
            ->throw()
            ->json('attributes.url');

        if (! is_string($url) || ! $this->trustedWingsUrl($url)) {
            throw new RuntimeException('Pterodactyl tidak mengembalikan URL upload Wings yang tepercaya.');
        }

        $separator = str_contains($url, '?') ? '&' : '?';
        $uploadUrl = $url.$separator.'directory='.rawurlencode($directory);

        $response = Http::withOptions(['allow_redirects' => false])
            ->timeout(120)
            ->attach('files', $file->getContent(), $file->getClientOriginalName())
            ->post($uploadUrl);

        if (! $response->successful()) {
            $response->throw();
            throw new RuntimeException('Upload file ke Wings gagal atau mengembalikan redirect yang tidak diizinkan.');
        }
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
        if (! is_string($url) || ! $this->trustedWingsUrl($url)) {
            throw new RuntimeException('Pterodactyl tidak mengembalikan URL download Wings yang tepercaya.');
        }
        return $url;
    }

    public function backups(User $user, HostingOrder $order): array
    {
        $this->ownedOrder($user, $order);
        return $this->request($user)->get('servers/'.$order->server_identifier.'/backups')->throw()->json('data', []);
    }

    public function createBackup(User $user, HostingOrder $order, ?string $name = null): array
    {
        $this->ownedOrder($user, $order);
        return $this->request($user)->post('servers/'.$order->server_identifier.'/backups', array_filter(['name' => $name]))->throw()->json('attributes', []);
    }

    public function deleteBackup(User $user, HostingOrder $order, string $backupId): void
    {
        $this->ownedOrder($user, $order);
        $this->request($user)->delete('servers/'.$order->server_identifier.'/backups/'.$backupId)->throw();
    }

    public function restoreBackup(User $user, HostingOrder $order, string $backupId, bool $truncate): void
    {
        $this->ownedOrder($user, $order);
        $this->request($user)->post('servers/'.$order->server_identifier.'/backups/'.$backupId.'/restore', ['truncate' => $truncate])->throw();
    }

    public function databases(User $user, HostingOrder $order): array
    {
        $this->ownedOrder($user, $order);
        return $this->request($user)->get('servers/'.$order->server_identifier.'/databases')->throw()->json('data', []);
    }

    public function createDatabase(User $user, HostingOrder $order, string $name, string $remote = '%'): array
    {
        $this->ownedOrder($user, $order);
        return $this->request($user)->post('servers/'.$order->server_identifier.'/databases?include=password', [
            'database' => $name,
            'remote' => $remote,
        ])->throw()->json('attributes', []);
    }

    public function deleteDatabase(User $user, HostingOrder $order, string $databaseId): void
    {
        $this->ownedOrder($user, $order);
        $this->request($user)->delete('servers/'.$order->server_identifier.'/databases/'.$databaseId)->throw();
    }

    public function rotateDatabasePassword(User $user, HostingOrder $order, string $databaseId): array
    {
        $this->ownedOrder($user, $order);
        return $this->request($user)->post('servers/'.$order->server_identifier.'/databases/'.$databaseId.'/rotate-password?include=password')->throw()->json('attributes', []);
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

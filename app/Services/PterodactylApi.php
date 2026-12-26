<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class PterodactylApi
{
    private function request(): PendingRequest
    {
        $baseUrl = Setting::value('pterodactyl_url');
        $encryptedKey = Setting::value('pterodactyl_api_key');

        if (! filled($baseUrl) || ! filled($encryptedKey)) {
            throw new RuntimeException('URL dan Application API key Pterodactyl belum dikonfigurasi.');
        }

        try {
            $apiKey = Crypt::decryptString($encryptedKey);
        } catch (\Throwable) {
            throw new RuntimeException('Application API key tidak dapat dibuka. Simpan ulang API key di pengaturan.');
        }

        return Http::baseUrl(rtrim($baseUrl, '/').'/api/application/')
            ->withOptions(['allow_redirects' => false])
            ->acceptJson()
            ->withToken($apiKey)
            ->timeout(20)
            ->connectTimeout(5);
    }

    /**
     * Verify the read permissions needed by ZY4 synchronization.
     *
     * @return array{version?: string, users: int|null, nodes: int|null, servers: int|null, nests: int|null}
     */
    public function testConnection(): array
    {
        $request = $this->request();
        $results = [];
        $version = null;

        foreach (['users', 'nodes', 'servers', 'nests'] as $endpoint) {
            $response = $request->get($endpoint, ['per_page' => 1])->throw();
            $payload = $response->json();

            if (! is_array($payload) || ! is_array($payload['data'] ?? null)) {
                throw new RuntimeException('Respons endpoint '.$endpoint.' Pterodactyl tidak sesuai format yang diharapkan.');
            }

            $results[$endpoint] = data_get($payload, 'meta.pagination.total');
            $version ??= $response->header('X-Pterodactyl-Version');

            if ($endpoint === 'nodes' && isset($payload['data'][0]['attributes']['id'])) {
                $nodeId = (int) $payload['data'][0]['attributes']['id'];
                $allocations = $request->get('nodes/'.$nodeId.'/allocations', ['per_page' => 1])->throw()->json();

                if (! is_array($allocations) || ! is_array($allocations['data'] ?? null)) {
                    throw new RuntimeException('Respons endpoint allocations Pterodactyl tidak sesuai format yang diharapkan.');
                }
            }
        }

        return [
            'version' => $version,
            'users' => $results['users'],
            'nodes' => $results['nodes'],
            'servers' => $results['servers'],
            'nests' => $results['nests'],
        ];
    }

    public function locations(): array
    {
        return $this->getAllData('locations');
    }

    public function nodes(): array
    {
        return $this->getAllData('nodes');
    }

    public function allocations(int $nodeId): array
    {
        return $this->getAllData('nodes/'.$nodeId.'/allocations');
    }

    public function servers(): array
    {
        return $this->getAllData('servers');
    }

    public function findServerByExternalId(string $externalId): ?array
    {
        $servers = $this->request()->get('servers', [
            'filter[external_id]' => $externalId,
            'per_page' => 1,
        ])->throw()->json('data', []);

        foreach ($servers as $server) {
            $attributes = $server['attributes'] ?? [];
            if (($attributes['external_id'] ?? null) === $externalId) {
                return $attributes;
            }
        }

        return null;
    }

    public function findOrCreateUser(string $name, string $email): int
    {
        $existing = $this->request()->get('users', [
            'filter[email]' => $email,
            'per_page' => 1,
        ])->throw()->json('data', []);

        if (is_array($existing) && isset($existing[0]['attributes']['id'])) {
            return (int) $existing[0]['attributes']['id'];
        }

        $parts = preg_split('/\s+/', trim($name), 2) ?: [];
        $firstName = $parts[0] ?: 'Customer';
        $lastName = $parts[1] ?? 'ZY4';
        $username = 'zy4'.Str::lower(Str::random(12));

        $created = $this->request()->post('users', [
            'email' => $email,
            'username' => $username,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'root_admin' => false,
            'language' => 'en',
        ])->throw()->json('attributes');

        $id = (int) ($created['id'] ?? 0);
        if ($id < 1) {
            throw new RuntimeException('Pterodactyl tidak mengembalikan ID user yang valid.');
        }

        return $id;
    }

    public function createServer(array $payload): array
    {
        $attributes = $this->request()->post('servers', $payload)->throw()->json('attributes');
        if (! is_array($attributes) || empty($attributes['id']) || empty($attributes['identifier'])) {
            throw new RuntimeException('Pterodactyl tidak mengembalikan identitas server yang valid.');
        }

        return $attributes;
    }

    public function suspendServer(int $serverId): void
    {
        $this->request()->post('servers/'.$serverId.'/suspend')->throw();
    }

    public function unsuspendServer(int $serverId): void
    {
        $this->request()->post('servers/'.$serverId.'/unsuspend')->throw();
    }

    public function deleteServer(int $serverId): void
    {
        $this->request()->delete('servers/'.$serverId)->throw();
    }

    public function nests(): array
    {
        return $this->getAllData('nests');
    }

    public function eggs(int $nestId): array
    {
        return $this->getAllData('nests/'.$nestId.'/eggs', ['include' => 'variables']);
    }

    /**
     * Fetch every page before returning. A failed page throws so callers never
     * mistake a partial catalog for a complete synchronization.
     */
    private function getAllData(string $endpoint, array $extraQuery = []): array
    {
        $items = [];
        $page = 1;
        $totalPages = 1;

        do {
            $payload = $this->request()
                ->get($endpoint, [...$extraQuery, 'per_page' => 100, 'page' => $page])
                ->throw()
                ->json();

            if (! is_array($payload) || ! is_array($payload['data'] ?? null)) {
                throw new RuntimeException('Respons endpoint '.$endpoint.' tidak valid.');
            }

            foreach ($payload['data'] as $item) {
                if (is_array($item)) {
                    if (isset($item['attributes']) && is_array($item['attributes'])) {
                    $attributes = $item['attributes'];
                    if (isset($item['relationships']) && is_array($item['relationships'])) {
                        $attributes['relationships'] = $item['relationships'];
                    }
                    $items[] = $attributes;
                } else {
                    $items[] = $item;
                }
                }
            }

            $reportedPages = data_get($payload, 'meta.pagination.total_pages');
            $totalPages = is_numeric($reportedPages) ? max(1, (int) $reportedPages) : $page;
            $page++;

            if ($page > 1001) {
                throw new RuntimeException('Sinkronisasi dihentikan karena jumlah halaman API melebihi batas aman.');
            }
        } while ($page <= $totalPages);

        return $items;
    }
}

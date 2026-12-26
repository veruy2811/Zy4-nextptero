<?php

namespace App\\Services;

use App\\Models\\Setting;
use Illuminate\\Http\\Client\\PendingRequest;
use Illuminate\\Support\\Facades\\Crypt;
use Illuminate\\Support\\Facades\\Http;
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
        } catch (\\Throwable) {
            throw new RuntimeException('Application API key tidak dapat dibuka. Simpan ulang API key di pengaturan.');
        }

        return Http::baseUrl(rtrim($baseUrl, '/').'/api/application/')
            ->acceptJson()
            ->withToken($apiKey)
            ->timeout(20)
            ->connectTimeout(5);
    }

    /**
     * Verify the Application API key using a read-only endpoint.
     *
     * @return array{version?: string, users: int|null}
     */
    public function testConnection(): array
    {
        $response = $this->request()->get('users', ['per_page' => 1])->throw();
        $payload = $response->json();

        if (! is_array($payload) || ! array_key_exists('data', $payload)) {
            throw new RuntimeException('Respons API Pterodactyl tidak sesuai format yang diharapkan.');
        }

        return [
            'version' => $response->header('X-Pterodactyl-Version'),
            'users' => data_get($payload, 'meta.pagination.total'),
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

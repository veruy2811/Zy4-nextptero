<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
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
            ->acceptJson()
            ->withToken($apiKey)
            ->timeout(12)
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

    /** Read-only helpers for the upcoming product and Egg synchronization module. */
    public function locations(): array
    {
        return $this->getData('locations');
    }

    public function nodes(): array
    {
        return $this->getData('nodes');
    }

    public function nests(): array
    {
        return $this->getData('nests');
    }

    private function getData(string $endpoint): array
    {
        $payload = $this->request()->get($endpoint, ['per_page' => 100])->throw()->json();

        if (! is_array($payload) || ! is_array($payload['data'] ?? null)) {
            throw new RuntimeException('Respons endpoint '.$endpoint.' tidak valid.');
        }

        return array_map(
            static fn (array $item): array => $item['attributes'] ?? $item,
            $payload['data']
        );
    }
}

<?php

namespace App\\Http\\Controllers\\Admin;

use App\\Http\\Controllers\\Controller;
use App\\Models\\AdminAuditLog;
use App\\Models\\PterodactylEgg;
use App\\Models\\Setting;
use App\\Services\\PterodactylApi;
use Illuminate\\Contracts\\View\\View;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Crypt;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Validation\\ValidationException;

class PterodactylController extends Controller
{
    public function settings(): View
    {
        return view('admin.pterodactyl.settings', [
            'baseUrl' => Setting::value('pterodactyl_url', ''),
            'hasApiKey' => filled(Setting::value('pterodactyl_api_key')),
            'lastTest' => Setting::value('pterodactyl_last_test'),
            'eggs' => PterodactylEgg::query()->where('is_available', true)->orderBy('nest_name')->orderBy('name')->limit(100)->get(),
            'eggCount' => PterodactylEgg::query()->where('is_available', true)->count(),
            'lastEggSync' => Setting::value('pterodactyl_eggs_last_sync'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'base_url' => ['required', 'url', 'max:255'],
            'api_key' => ['nullable', 'string', 'min:20', 'max:255'],
        ]);

        $url = rtrim($validated['base_url'], '/');
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($scheme !== 'https' && ! in_array($host, ['localhost', '127.0.0.1'], true)) {
            throw ValidationException::withMessages([
                'base_url' => 'Gunakan HTTPS. HTTP hanya diizinkan untuk localhost.',
            ]);
        }

        $oldUrl = Setting::value('pterodactyl_url');
        Setting::put('pterodactyl_url', $url);
        if (filled($validated['api_key'] ?? null)) {
            Setting::put('pterodactyl_api_key', Crypt::encryptString($validated['api_key']));
        }

        AdminAuditLog::record('pterodactyl.settings.updated', null, [
            'url_changed' => $oldUrl !== $url,
            'api_key_replaced' => filled($validated['api_key'] ?? null),
        ]);

        return back()->with('status', 'Pengaturan koneksi Pterodactyl disimpan. Lakukan tes koneksi.');
    }

    public function test(PterodactylApi $api): RedirectResponse
    {
        try {
            $result = $api->testConnection();
            Setting::put('pterodactyl_last_test', now()->toIso8601String());
            AdminAuditLog::record('pterodactyl.connection.tested', null, [
                'success' => true,
                'version' => $result['version'] ?? null,
            ]);

            return back()->with('status', 'Koneksi API berhasil. Pterodactyl merespons dengan benar.');
        } catch (\\Throwable $exception) {
            AdminAuditLog::record('pterodactyl.connection.tested', null, [
                'success' => false,
                'error' => mb_substr($exception->getMessage(), 0, 300),
            ]);

            return back()->withErrors(['connection' => 'Tes koneksi gagal: '.$exception->getMessage()]);
        }
    }

    public function syncEggs(PterodactylApi $api): RedirectResponse
    {
        try {
            $nests = $api->nests();
            $catalog = [];

            foreach ($nests as $nest) {
                $nestId = (int) ($nest['id'] ?? 0);
                if ($nestId < 1) {
                    continue;
                }

                foreach ($api->eggs($nestId) as $egg) {
                    $eggId = (int) ($egg['id'] ?? 0);
                    $uuid = (string) ($egg['uuid'] ?? '');
                    if ($eggId < 1 || $uuid === '') {
                        continue;
                    }

                    $catalog[] = [
                        'pterodactyl_id' => $eggId,
                        'nest_id' => $nestId,
                        'nest_name' => (string) ($nest['name'] ?? 'Unknown nest'),
                        'uuid' => $uuid,
                        'name' => (string) ($egg['name'] ?? 'Unnamed egg'),
                        'description' => $egg['description'] ?? null,
                        'docker_image' => $egg['docker_image'] ?? null,
                        'startup' => $egg['startup'] ?? null,
                        'config' => json_encode([
                            'config' => $egg['config'] ?? [],
                            'script' => $egg['script'] ?? [],
                            'variables' => data_get($egg, 'relationships.variables.data', []),
                        ], JSON_THROW_ON_ERROR),
                        'is_available' => true,
                        'synced_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }

            DB::transaction(function () use ($catalog): void {
                PterodactylEgg::query()->update(['is_available' => false]);
                foreach (array_chunk($catalog, 100) as $chunk) {
                    PterodactylEgg::query()->upsert(
                        $chunk,
                        ['pterodactyl_id'],
                        ['nest_id', 'nest_name', 'uuid', 'name', 'description', 'docker_image', 'startup', 'config', 'is_available', 'synced_at', 'updated_at']
                    );
                }

                Setting::put('pterodactyl_eggs_last_sync', now()->toIso8601String());
            });

            AdminAuditLog::record('pterodactyl.eggs.synced', null, [
                'nests' => count($nests),
                'eggs' => count($catalog),
            ]);

            return back()->with('status', count($catalog).' Egg berhasil disinkronkan dari '.count($nests).' Nest. Tidak ada resource Pterodactyl yang diubah.');
        } catch (\\Throwable $exception) {
            AdminAuditLog::record('pterodactyl.eggs.sync_failed', null, [
                'error' => mb_substr($exception->getMessage(), 0, 300),
            ]);

            return back()->withErrors(['sync' => 'Sinkronisasi Egg gagal; data sinkronisasi sebelumnya tetap dipertahankan. '.$exception->getMessage()]);
        }
    }
}

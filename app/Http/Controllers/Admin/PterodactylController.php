<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Setting;
use App\Services\PterodactylApi;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

class PterodactylController extends Controller
{
    public function settings(): View
    {
        return view('admin.pterodactyl.settings', [
            'baseUrl' => Setting::value('pterodactyl_url', ''),
            'hasApiKey' => filled(Setting::value('pterodactyl_api_key')),
            'lastTest' => Setting::value('pterodactyl_last_test'),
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
        } catch (\Throwable $exception) {
            AdminAuditLog::record('pterodactyl.connection.tested', null, [
                'success' => false,
                'error' => mb_substr($exception->getMessage(), 0, 300),
            ]);

            return back()->withErrors(['connection' => 'Tes koneksi gagal: '.$exception->getMessage()]);
        }
    }
}

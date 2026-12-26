<?php

namespace App\Http\Controllers;

use App\Services\PterodactylClientApi;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ClientApiKeyController extends Controller
{
    public function show(): View
    {
        return view('settings.client-api-key', [
            'connected' => filled(auth()->user()->pterodactyl_client_api_key),
            'panelUrl' => config('zy4.pterodactyl_domain'),
        ]);
    }

    public function update(Request $request, PterodactylClientApi $api): RedirectResponse
    {
        $validated = $request->validate([
            'client_api_key' => ['required', 'string', 'min:20', 'max:255', 'regex:/^ptlc_[A-Za-z0-9]+$/'],
        ]);

        try {
            $api->testConnection($request->user(), $validated['client_api_key']);
        } catch (\Throwable $exception) {
            throw ValidationException::withMessages([
                'client_api_key' => 'Client API key tidak dapat diverifikasi. Pastikan key aktif dan email akun Pterodactyl sama dengan email akun ZY4.',
            ]);
        }

        $request->user()->forceFill([
            'pterodactyl_client_api_key' => $validated['client_api_key'],
        ])->save();

        return back()->with('status', 'Client API key berhasil diverifikasi dan disimpan secara terenkripsi.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['pterodactyl_client_api_key' => null])->save();

        return back()->with('status', 'Koneksi Client API dilepas dari akun ZY4.');
    }
}

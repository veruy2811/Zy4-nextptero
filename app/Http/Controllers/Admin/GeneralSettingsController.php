<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Setting;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class GeneralSettingsController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings.general', [
            'settings' => [
                'store_name' => Setting::value('store_name', config('app.name', 'ZY4 Hosting')),
                'store_tagline' => Setting::value('store_tagline', 'Cloud hosting untuk project Anda.'),
                'support_email' => Setting::value('support_email', ''),
                'support_url' => Setting::value('support_url', ''),
                'registration_enabled' => Setting::value('registration_enabled', '1') === '1',
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'store_name' => ['required', 'string', 'max:100'],
            'store_tagline' => ['required', 'string', 'max:180'],
            'support_email' => ['nullable', 'email', 'max:190'],
            'support_url' => ['nullable', 'url', 'max:255'],
            'registration_enabled' => ['nullable', 'boolean'],
        ]);

        Setting::put('store_name', trim($data['store_name']));
        Setting::put('store_tagline', trim($data['store_tagline']));
        Setting::put('support_email', $data['support_email'] ?? '');
        Setting::put('support_url', $data['support_url'] ?? '');
        Setting::put('registration_enabled', $request->boolean('registration_enabled') ? '1' : '0');

        AdminAuditLog::record('settings.general.updated', null, [
            'store_name' => $data['store_name'],
            'registration_enabled' => $request->boolean('registration_enabled'),
        ]);

        return back()->with('status', 'Pengaturan umum berhasil disimpan.');
    }
}

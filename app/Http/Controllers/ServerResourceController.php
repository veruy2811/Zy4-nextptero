<?php

namespace App\Http\Controllers;

use App\Models\HostingOrder;
use App\Services\PterodactylClientApi;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ServerResourceController extends Controller
{
    private function authorizeOrder(Request $request, HostingOrder $order): void
    {
        abort_unless($order->user_id === $request->user()->id && $order->status === 'active', 404);
        abort_unless(filled($request->user()->pterodactyl_client_api_key), 403, 'Hubungkan Client API key terlebih dahulu.');
    }

    public function backups(Request $request, HostingOrder $order, PterodactylClientApi $api): View
    {
        $this->authorizeOrder($request, $order);
        $backups = $api->backups($request->user(), $order);

        return view('servers.backups', compact('order', 'backups'));
    }

    public function createBackup(Request $request, HostingOrder $order, PterodactylClientApi $api): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $validated = $request->validate(['name' => ['nullable', 'string', 'max:191']]);
        $limit = (int) data_get($order->product_snapshot, 'backup_limit', $order->product?->backup_limit ?? 0);
        $count = count($api->backups($request->user(), $order));
        if ($limit < 1 || $count >= $limit) {
            throw ValidationException::withMessages(['backup' => 'Batas backup paket sudah tercapai atau tidak tersedia.']);
        }

        $backup = $api->createBackup($request->user(), $order, $validated['name'] ?? null);

        return back()->with('status', 'Backup dimulai: '.($backup['name'] ?? $backup['uuid'] ?? 'OK'));
    }

    public function restoreBackup(Request $request, HostingOrder $order, string $backup, PterodactylClientApi $api): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $validated = $request->validate(['truncate' => ['required', 'boolean']]);
        $known = collect($api->backups($request->user(), $order))->contains(fn ($row) => (string) data_get($row, 'attributes.uuid') === $backup);
        abort_unless($known, 404);
        $api->restoreBackup($request->user(), $order, $backup, (bool) $validated['truncate']);

        return back()->with('status', 'Permintaan restore backup dikirim.');
    }

    public function deleteBackup(Request $request, HostingOrder $order, string $backup, PterodactylClientApi $api): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $known = collect($api->backups($request->user(), $order))->contains(fn ($row) => (string) data_get($row, 'attributes.uuid') === $backup);
        abort_unless($known, 404);
        $api->deleteBackup($request->user(), $order, $backup);

        return back()->with('status', 'Backup berhasil dihapus.');
    }

    public function databases(Request $request, HostingOrder $order, PterodactylClientApi $api): View
    {
        $this->authorizeOrder($request, $order);
        $databases = $api->databases($request->user(), $order);

        return view('servers.databases', compact('order', 'databases'));
    }

    public function createDatabase(Request $request, HostingOrder $order, PterodactylClientApi $api): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $validated = $request->validate([
            'database' => ['required', 'string', 'min:3', 'max:48', 'regex:/^[A-Za-z0-9_-]+$/'],
            'remote' => ['required', 'string', 'max:191', 'regex:/^[\w\-\/.%:]+$/'],
        ]);
        $limit = (int) data_get($order->product_snapshot, 'database_limit', $order->product?->database_limit ?? 0);
        $count = count($api->databases($request->user(), $order));
        if ($limit < 1 || $count >= $limit) {
            throw ValidationException::withMessages(['database' => 'Batas database paket sudah tercapai atau tidak tersedia.']);
        }

        $database = $api->createDatabase($request->user(), $order, $validated['database'], $validated['remote']);
        $credentials = [
            'name' => $database['name'] ?? '',
            'username' => $database['username'] ?? '',
            'host' => data_get($database, 'host.address', ''),
            'port' => data_get($database, 'host.port', 3306),
            'password' => data_get($database, 'relationships.password.attributes.password', ''),
        ];

        return redirect()->route('servers.databases', $order)->with('new_database_credentials', $credentials)->with('status', 'Database berhasil dibuat. Simpan password ini sekarang.');
    }

    public function rotateDatabase(Request $request, HostingOrder $order, string $database, PterodactylClientApi $api): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $known = collect($api->databases($request->user(), $order))->contains(fn ($row) => (string) data_get($row, 'attributes.id') === $database);
        abort_unless($known, 404);
        $result = $api->rotateDatabasePassword($request->user(), $order, $database);
        $credentials = [
            'name' => $result['name'] ?? '',
            'username' => $result['username'] ?? '',
            'host' => data_get($result, 'host.address', ''),
            'port' => data_get($result, 'host.port', 3306),
            'password' => data_get($result, 'relationships.password.attributes.password', ''),
        ];

        return redirect()->route('servers.databases', $order)->with('new_database_credentials', $credentials)->with('status', 'Password database berhasil dirotasi. Simpan password baru ini.');
    }

    public function deleteDatabase(Request $request, HostingOrder $order, string $database, PterodactylClientApi $api): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $known = collect($api->databases($request->user(), $order))->contains(fn ($row) => (string) data_get($row, 'attributes.id') === $database);
        abort_unless($known, 404);
        $api->deleteDatabase($request->user(), $order, $database);

        return back()->with('status', 'Database berhasil dihapus.');
    }
}

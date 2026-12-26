<?php

namespace App\Http\Controllers;

use App\Models\HostingOrder;
use App\Services\PterodactylClientApi;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FileManagerController extends Controller
{
    private function authorizeOrder(Request $request, HostingOrder $order): void
    {
        abort_unless($order->user_id === $request->user()->id && $order->status === 'active', 404);
        abort_unless(filled($request->user()->pterodactyl_client_api_key), 403, 'Hubungkan Client API key terlebih dahulu.');
    }

    private function safePath(?string $path): string
    {
        $decoded = trim((string) $path);

        // Decode repeatedly so double-encoded traversal sequences cannot bypass checks.
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $next = rawurldecode($decoded);
            if ($next === $decoded) {
                break;
            }
            $decoded = $next;
        }

        abort_if(rawurldecode($decoded) !== $decoded, 422, 'Path terlalu banyak dienkode.');

        abort_if(
            str_contains($decoded, "\0")
                || preg_match('/[\x00-\x1F\x7F]/', $decoded)
                || preg_match('/%(?:2e|2f|5c)/i', $decoded),
            422,
            'Path tidak valid.'
        );

        $path = str_replace('\\', '/', $decoded);
        $segments = array_values(array_filter(explode('/', $path), fn ($segment) => $segment !== '' && $segment !== '.'));
        abort_if(in_array('..', $segments, true), 422, 'Path tidak valid.');

        return '/'.implode('/', $segments);
    }

    public function index(Request $request, HostingOrder $order, PterodactylClientApi $api): View
    {
        $this->authorizeOrder($request, $order);
        $directory = $this->safePath($request->query('directory', '/'));
        $entries = $api->files($request->user(), $order, $directory);

        return view('files.index', compact('order', 'directory', 'entries'));
    }

    public function edit(Request $request, HostingOrder $order, PterodactylClientApi $api): View
    {
        $this->authorizeOrder($request, $order);
        $path = $this->safePath($request->query('file'));
        $content = $api->readFile($request->user(), $order, $path);

        return view('files.edit', compact('order', 'path', 'content'));
    }

    public function update(Request $request, HostingOrder $order, PterodactylClientApi $api): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $validated = $request->validate([
            'file' => ['required', 'string', 'max:1024'],
            'content' => ['required', 'string', 'max:2000000'],
        ]);
        $path = $this->safePath($validated['file']);
        $api->writeFile($request->user(), $order, $path, $validated['content']);

        return redirect()->route('servers.files.edit', ['order' => $order, 'file' => $path])->with('status', 'File berhasil disimpan.');
    }

    public function upload(Request $request, HostingOrder $order, PterodactylClientApi $api): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $validated = $request->validate([
            'directory' => ['nullable', 'string', 'max:1024'],
            'file' => ['required', 'file', 'max:102400'],
        ]);
        $directory = $this->safePath($validated['directory'] ?? '/');
        $api->uploadFile($request->user(), $order, $validated['file'], $directory);

        return back()->with('status', 'File berhasil diupload.');
    }

    public function createFolder(Request $request, HostingOrder $order, PterodactylClientApi $api): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $validated = $request->validate([
            'directory' => ['nullable', 'string', 'max:1024'],
            'name' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._ -]+$/'],
        ]);
        $directory = $this->safePath($validated['directory'] ?? '/');
        $api->createFolder($request->user(), $order, $directory, $validated['name']);

        return redirect()->route('servers.files', ['order' => $order, 'directory' => $directory])->with('status', 'Folder berhasil dibuat.');
    }

    public function delete(Request $request, HostingOrder $order, PterodactylClientApi $api): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $validated = $request->validate([
            'directory' => ['nullable', 'string', 'max:1024'],
            'file' => ['required', 'string', 'max:255'],
        ]);
        $directory = $this->safePath($validated['directory'] ?? '/');
        $file = basename(str_replace('\\', '/', $validated['file']));
        abort_if($file === '' || $file === '.' || $file === '..', 422);
        $api->deleteFiles($request->user(), $order, $directory, [$file]);

        return redirect()->route('servers.files', ['order' => $order, 'directory' => $directory])->with('status', 'File/folder berhasil dihapus.');
    }

    public function rename(Request $request, HostingOrder $order, PterodactylClientApi $api): RedirectResponse
    {
        $this->authorizeOrder($request, $order);
        $validated = $request->validate([
            'directory' => ['nullable', 'string', 'max:1024'],
            'from' => ['required', 'string', 'max:255'],
            'to' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9._ -]+$/'],
        ]);
        $directory = $this->safePath($validated['directory'] ?? '/');
        $from = basename(str_replace('\\', '/', $validated['from']));
        abort_if($from === '' || $from === '.' || $from === '..', 422);
        $api->renameFiles($request->user(), $order, $directory, $from, $validated['to']);

        return redirect()->route('servers.files', ['order' => $order, 'directory' => $directory])->with('status', 'Nama file/folder berhasil diubah.');
    }

    public function download(Request $request, HostingOrder $order, PterodactylClientApi $api)
    {
        $this->authorizeOrder($request, $order);
        $validated = $request->validate(['file' => ['required', 'string', 'max:1024']]);

        return redirect()->away($api->downloadUrl($request->user(), $order, $this->safePath($validated['file'])));
    }
}

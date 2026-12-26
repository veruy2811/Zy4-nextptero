<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\PterodactylEgg;
use App\Models\PterodactylNode;
use App\Models\Setting;
use App\Services\PterodactylApi;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
            'nodes' => PterodactylNode::query()->where('is_available', true)->orderByDesc('priority')->orderBy('name')->get(),
            'nodeCount' => PterodactylNode::query()->where('is_available', true)->count(),
            'lastNodeSync' => Setting::value('pterodactyl_nodes_last_sync'),
            'allocationCount' => \App\Models\PterodactylAllocation::query()->where('is_available', true)->where('is_assigned', false)->count(),
            'lastAllocationSync' => Setting::value('pterodactyl_allocations_last_sync'),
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

    public function updateNodePriorities(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'priorities' => ['required', 'array'],
            'priorities.*' => ['required', 'integer', 'min:0', 'max:10000'],
        ]);

        DB::transaction(function () use ($data): void {
            foreach ($data['priorities'] as $nodeId => $priority) {
                PterodactylNode::query()
                    ->where('pterodactyl_id', (int) $nodeId)
                    ->update(['priority' => (int) $priority]);
            }
        });

        AdminAuditLog::record('pterodactyl.nodes.priority_updated', null, [
            'priorities' => $data['priorities'],
        ]);

        return back()->with('status', 'Prioritas Node berhasil disimpan. Nilai lebih tinggi akan dipilih lebih dahulu.');
    }

    public function syncNodes(PterodactylApi $api): RedirectResponse
    {
        try {
            $remoteNodes = $api->nodes();
            $remoteServers = $api->servers();
            $managedOrders = \App\Models\HostingOrder::query()
                ->whereIn('status', ['provisioning', 'active', 'suspended'])
                ->get(['uuid', 'pterodactyl_server_id']);
            $managedExternalIds = $managedOrders->pluck('uuid')->all();
            $managedServerIds = $managedOrders->pluck('pterodactyl_server_id')->filter()->map(fn ($id) => (int) $id)->all();
            $externalUsage = [];

            foreach ($remoteServers as $server) {
                if (in_array((string) ($server['external_id'] ?? ''), $managedExternalIds, true)
                    || in_array((int) ($server['id'] ?? 0), $managedServerIds, true)) {
                    continue;
                }

                $nodeId = (int) ($server['node'] ?? 0);
                if ($nodeId < 1) {
                    continue;
                }

                $externalUsage[$nodeId]['memory'] = ($externalUsage[$nodeId]['memory'] ?? 0)
                    + max(0, (int) data_get($server, 'limits.memory', 0));
                $externalUsage[$nodeId]['disk'] = ($externalUsage[$nodeId]['disk'] ?? 0)
                    + max(0, (int) data_get($server, 'limits.disk', 0));
            }

            $catalog = [];

            foreach ($remoteNodes as $node) {
                $nodeId = (int) ($node['id'] ?? 0);
                if ($nodeId < 1) {
                    continue;
                }

                $catalog[] = [
                    'pterodactyl_id' => $nodeId,
                    'name' => (string) ($node['name'] ?? 'Unnamed node'),
                    'fqdn' => (string) ($node['fqdn'] ?? ''),
                    'scheme' => (string) ($node['scheme'] ?? 'https'),
                    'location_id' => isset($node['location_id']) ? (int) $node['location_id'] : null,
                    'memory_mb' => (int) ($node['memory'] ?? 0),
                    'disk_mb' => (int) ($node['disk'] ?? 0),
                    'external_used_memory_mb' => (int) ($externalUsage[$nodeId]['memory'] ?? 0),
                    'external_used_disk_mb' => (int) ($externalUsage[$nodeId]['disk'] ?? 0),
                    'external_usage_synced_at' => now(),
                    'maintenance_mode' => (bool) ($node['maintenance_mode'] ?? false),
                    'is_available' => true,
                    'synced_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            DB::transaction(function () use ($catalog): void {
                PterodactylNode::query()->update(['is_available' => false]);
                foreach (array_chunk($catalog, 100) as $chunk) {
                    PterodactylNode::query()->upsert(
                        $chunk,
                        ['pterodactyl_id'],
                        ['name', 'fqdn', 'scheme', 'location_id', 'memory_mb', 'disk_mb', 'external_used_memory_mb', 'external_used_disk_mb', 'external_usage_synced_at', 'maintenance_mode', 'is_available', 'synced_at', 'updated_at']
                    );
                }
                Setting::put('pterodactyl_nodes_last_sync', now()->toIso8601String());
            });

            AdminAuditLog::record('pterodactyl.nodes.synced', null, ['nodes' => count($catalog)]);

            return back()->with('status', count($catalog).' Node berhasil disinkronkan. Belum ada resource Pterodactyl yang diubah.');
        } catch (\Throwable $exception) {
            AdminAuditLog::record('pterodactyl.nodes.sync_failed', null, [
                'error' => mb_substr($exception->getMessage(), 0, 300),
            ]);

            return back()->withErrors(['nodes' => 'Sinkronisasi Node gagal; data sebelumnya tetap dipertahankan. '.$exception->getMessage()]);
        }
    }

    public function syncAllocations(PterodactylApi $api): RedirectResponse
    {
        try {
            $nodes = PterodactylNode::query()->where('is_available', true)->get();
            $catalog = [];

            foreach ($nodes as $node) {
                foreach ($api->allocations((int) $node->pterodactyl_id) as $allocation) {
                    $allocationId = (int) ($allocation['id'] ?? 0);
                    if ($allocationId < 1) {
                        continue;
                    }

                    $catalog[] = [
                        'pterodactyl_id' => $allocationId,
                        'node_pterodactyl_id' => $node->pterodactyl_id,
                        'ip' => (string) ($allocation['ip'] ?? ''),
                        'alias' => $allocation['alias'] ?? null,
                        'port' => (int) ($allocation['port'] ?? 0),
                        'is_assigned' => (bool) ($allocation['assigned'] ?? false),
                        'is_available' => true,
                        'synced_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }

            DB::transaction(function () use ($catalog): void {
                \App\Models\PterodactylAllocation::query()->update(['is_available' => false]);
                foreach (array_chunk($catalog, 200) as $chunk) {
                    \App\Models\PterodactylAllocation::query()->upsert(
                        $chunk,
                        ['pterodactyl_id'],
                        ['node_pterodactyl_id', 'ip', 'alias', 'port', 'is_assigned', 'is_available', 'synced_at', 'updated_at']
                    );
                }
                Setting::put('pterodactyl_allocations_last_sync', now()->toIso8601String());
            });

            AdminAuditLog::record('pterodactyl.allocations.synced', null, ['allocations' => count($catalog)]);
            return back()->with('status', count($catalog).' Allocation berhasil disinkronkan.');
        } catch (\Throwable $exception) {
            AdminAuditLog::record('pterodactyl.allocations.sync_failed', null, [
                'error' => mb_substr($exception->getMessage(), 0, 300),
            ]);
            return back()->withErrors(['allocations' => 'Sinkronisasi Allocation gagal; data sebelumnya tetap dipertahankan. '.$exception->getMessage()]);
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
        } catch (\Throwable $exception) {
            AdminAuditLog::record('pterodactyl.eggs.sync_failed', null, [
                'error' => mb_substr($exception->getMessage(), 0, 300),
            ]);

            return back()->withErrors(['sync' => 'Sinkronisasi Egg gagal; data sinkronisasi sebelumnya tetap dipertahankan. '.$exception->getMessage()]);
        }
    }
}

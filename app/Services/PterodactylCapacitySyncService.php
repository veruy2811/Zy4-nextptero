<?php

namespace App\Services;

use App\Models\HostingOrder;
use App\Models\PterodactylNode;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

class PterodactylCapacitySyncService
{
    public function __construct(private readonly PterodactylApi $api) {}

    /**
     * Aggregate resource reservations for servers not managed by ZY4.
     *
     * @param  array<int, array<string, mixed>>  $servers
     * @return array<int, array{memory: int, disk: int}>
     */
    public function aggregate(array $servers): array
    {
        $managedOrders = HostingOrder::query()
            ->whereIn('status', ['provisioning', 'active', 'suspended'])
            ->get(['uuid', 'pterodactyl_server_id']);
        $managedExternalIds = $managedOrders->pluck('uuid')->all();
        $managedServerIds = $managedOrders->pluck('pterodactyl_server_id')->filter()->map(fn ($id) => (int) $id)->all();
        $usage = [];

        foreach ($servers as $server) {
            if (in_array((string) ($server['external_id'] ?? ''), $managedExternalIds, true)
                || in_array((int) ($server['id'] ?? 0), $managedServerIds, true)) {
                continue;
            }

            $nodeId = (int) ($server['node'] ?? 0);
            if ($nodeId < 1) {
                continue;
            }

            $usage[$nodeId]['memory'] = ($usage[$nodeId]['memory'] ?? 0)
                + max(0, (int) data_get($server, 'limits.memory', 0));
            $usage[$nodeId]['disk'] = ($usage[$nodeId]['disk'] ?? 0)
                + max(0, (int) data_get($server, 'limits.disk', 0));
        }

        return $usage;
    }

    /**
     * Refresh every synced Node's external reservation snapshot atomically.
     * If the API request fails, the previous snapshot is left untouched.
     */
    public function sync(): int
    {
        $usage = $this->aggregate($this->api->servers());

        DB::transaction(function () use ($usage): void {
            $syncedAt = now();

            PterodactylNode::query()->each(function (PterodactylNode $node) use ($usage, $syncedAt): void {
                $nodeUsage = $usage[$node->pterodactyl_id] ?? [];
                $node->forceFill([
                    'external_used_memory_mb' => (int) ($nodeUsage['memory'] ?? 0),
                    'external_used_disk_mb' => (int) ($nodeUsage['disk'] ?? 0),
                    'external_usage_synced_at' => $syncedAt,
                ])->save();
            });

            Setting::put('pterodactyl_capacity_last_sync', $syncedAt->toIso8601String());
        }, 3);

        return PterodactylNode::query()->count();
    }
}

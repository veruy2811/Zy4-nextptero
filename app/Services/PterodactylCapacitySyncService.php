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
     * @param  array<int, array{memory_mb: int, disk_mb: int}>  $capacityOverrides
     * @return array<int, array{memory: int, disk: int}>
     */
    public function aggregate(array $servers, array $capacityOverrides = []): array
    {
        $nodeIds = collect($servers)->pluck('node')->map(fn ($id) => (int) $id)->filter()->unique()->all();
        $nodeCapacities = PterodactylNode::query()
            ->whereIn('pterodactyl_id', $nodeIds)
            ->get(['pterodactyl_id', 'memory_mb', 'disk_mb'])
            ->mapWithKeys(fn (PterodactylNode $node) => [
                $node->pterodactyl_id => ['memory_mb' => $node->memory_mb, 'disk_mb' => $node->disk_mb],
            ])
            ->all();
        $nodeCapacities = array_replace($nodeCapacities, $capacityOverrides);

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

            $memoryLimit = max(0, (int) data_get($server, 'limits.memory', 0));
            $diskLimit = max(0, (int) data_get($server, 'limits.disk', 0));

            // Pterodactyl uses 0 for an unlimited resource limit. Treat it as
            // the full Node capacity so another order cannot overcommit it.
            if ($memoryLimit === 0) {
                $memoryLimit = (int) ($nodeCapacities[$nodeId]['memory_mb'] ?? 0);
            }
            if ($diskLimit === 0) {
                $diskLimit = (int) ($nodeCapacities[$nodeId]['disk_mb'] ?? 0);
            }

            $usage[$nodeId]['memory'] = ($usage[$nodeId]['memory'] ?? 0) + $memoryLimit;
            $usage[$nodeId]['disk'] = ($usage[$nodeId]['disk'] ?? 0) + $diskLimit;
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

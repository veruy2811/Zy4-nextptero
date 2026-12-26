<?php

namespace App\Services;

use App\Models\AdminAuditLog;
use App\Models\HostingOrder;
use App\Models\PterodactylAllocation;
use App\Models\PterodactylEgg;
use App\Models\PterodactylNode;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class HostingProvisioningService
{
    public function __construct(
        private readonly WalletService $wallet,
        private readonly PterodactylApi $api,
    ) {}

    public function purchase(User $user, Product $product, string $serverName): HostingOrder
    {
        $order = DB::transaction(function () use ($user, $product, $serverName): HostingOrder {
            $lockedProduct = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();

            if (! $lockedProduct->is_active || ($lockedProduct->stock !== null && $lockedProduct->stock < 1)) {
                throw ValidationException::withMessages(['product' => 'Paket sedang tidak tersedia.']);
            }

            if (! filled($lockedProduct->egg_uuid)) {
                throw ValidationException::withMessages(['product' => 'Egg Pterodactyl belum dikonfigurasi pada paket ini.']);
            }

            $egg = PterodactylEgg::query()->where('uuid', $lockedProduct->egg_uuid)->where('is_available', true)->first();
            if (! $egg) {
                throw ValidationException::withMessages(['product' => 'Egg paket tidak ditemukan. Sinkronkan Egg Pterodactyl terlebih dahulu.']);
            }

            $eggAvailable = $lockedProduct->egg_uuid
                ? PterodactylEgg::query()->where('uuid', $lockedProduct->egg_uuid)->where('is_available', true)->exists()
                : false;
            if (! $eggAvailable) {
                throw ValidationException::withMessages(['product' => 'Template Egg produk belum tersinkron atau tidak tersedia.']);
            }

            $allowedNodeIds = array_values(array_unique(array_map('intval', $lockedProduct->allowed_node_ids ?? [])));
            if ($allowedNodeIds === []) {
                throw ValidationException::withMessages(['product' => 'Admin belum mengizinkan Node untuk paket ini.']);
            }

            $allocation = $this->selectAllocation($allowedNodeIds, (int) $lockedProduct->ram_mb, (int) $lockedProduct->disk_mb);
            if (! $allocation) {
                $eligible = PterodactylNode::query()
                    ->whereIn('pterodactyl_id', $allowedNodeIds)
                    ->where('is_available', true)
                    ->where('maintenance_mode', false)
                    ->exists();
                if (! $eligible) {
                    throw ValidationException::withMessages(['allocation' => 'Tidak ada Node aktif yang diizinkan admin.']);
                }
            }

            $order = HostingOrder::create([
                'uuid' => (string) Str::uuid(),
                'user_id' => $user->id,
                'product_id' => $lockedProduct->id,
                'allocation_id' => $allocation?->pterodactyl_id,
                'server_name' => trim($serverName),
                'amount' => (int) $lockedProduct->price,
                'billing_period' => $lockedProduct->billing_period,
                'status' => $allocation ? 'provisioning' : 'queued',
                'product_snapshot' => $this->snapshotFor($lockedProduct),
            ]);

            $this->wallet->debit(
                $user,
                (int) $lockedProduct->price,
                'hosting-order-'.$order->uuid,
                'Pembelian '.$lockedProduct->name,
                'hosting_order',
                $order->id,
            );

            if ($lockedProduct->stock !== null) {
                $lockedProduct->decrement('stock');
            }

            return $order;
        }, 3);

        if ($order->status === 'queued') {
            $user->notify(new \App\Notifications\AccountActivityNotification([
                'title' => 'Pesanan masuk antrean',
                'message' => 'Allocation pada Node yang diizinkan sedang penuh. Pesanan akan diproses otomatis saat port tersedia.',
                'url' => route('orders.show', $order),
                'order_id' => $order->id,
                'status' => 'warning',
            ]));

            return $order->refresh();
        }

        return $this->provisionOrder($order, $user);
    }

    public function processQueuedOrder(HostingOrder $order): ?HostingOrder
    {
        $reserved = DB::transaction(function () use ($order): ?HostingOrder {
            $locked = HostingOrder::query()->whereKey($order->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== 'queued') {
                return null;
            }

            $snapshot = $locked->product_snapshot ?? [];
            if ($snapshot === []) {
                $legacyProduct = $locked->product;
                if (! $legacyProduct) {
                    return null;
                }
                $snapshot = $this->snapshotFor($legacyProduct);
                $locked->forceFill(['product_snapshot' => $snapshot])->save();
            }

            if ($locked->allocation_id) {
                // Explicit admin assignment may override the product's Node allowlist.
                $reservedIds = HostingOrder::query()
                    ->where('id', '!=', $locked->id)
                    ->whereNotNull('allocation_id')
                    ->whereIn('status', ['queued', 'provisioning', 'active', 'suspended'])
                    ->select('allocation_id');

                $allocation = PterodactylAllocation::query()
                    ->join('pterodactyl_nodes', 'pterodactyl_nodes.pterodactyl_id', '=', 'pterodactyl_allocations.node_pterodactyl_id')
                    ->where('pterodactyl_allocations.pterodactyl_id', $locked->allocation_id)
                    ->where('pterodactyl_allocations.is_available', true)
                    ->where('pterodactyl_allocations.is_assigned', false)
                    ->where('pterodactyl_nodes.is_available', true)
                    ->where('pterodactyl_nodes.maintenance_mode', false)
                    ->whereNotIn('pterodactyl_allocations.pterodactyl_id', $reservedIds)
                    ->select('pterodactyl_allocations.*')
                    ->lockForUpdate()
                    ->first();

                if ($allocation && ! $this->nodeHasCapacity(
                    (int) $allocation->node_pterodactyl_id,
                    $locked->id,
                    (int) ($snapshot['ram_mb'] ?? 0),
                    (int) ($snapshot['disk_mb'] ?? 0),
                )) {
                    $allocation = null;
                }
            } else {
                $allowedNodeIds = array_values(array_unique(array_map('intval', $snapshot['allowed_node_ids'] ?? [])));
                if ($allowedNodeIds === []) {
                    return null;
                }

                $allocation = $this->selectAllocation($allowedNodeIds, (int) ($snapshot['ram_mb'] ?? 0), (int) ($snapshot['disk_mb'] ?? 0));
            }

            if (! $allocation) {
                return null;
            }

            $locked->forceFill([
                'allocation_id' => $allocation->pterodactyl_id,
                'status' => 'provisioning',
                'provisioning_error' => null,
            ])->save();

            return $locked->fresh();
        }, 3);

        if (! $reserved) {
            return null;
        }

        return $this->provisionOrder($reserved, $reserved->user);
    }

    private function provisionOrder(HostingOrder $order, User $user): HostingOrder
    {
        $createdServerId = null;

        try {
            $snapshot = $order->product_snapshot ?? [];
            if ($snapshot === []) {
                $legacyProduct = $order->product;
                if (! $legacyProduct) {
                    throw new \RuntimeException('Snapshot paket tidak tersedia untuk provisioning.');
                }
                $snapshot = $this->snapshotFor($legacyProduct);
                $order->forceFill(['product_snapshot' => $snapshot])->save();
            }
            $egg = PterodactylEgg::query()->where('uuid', $snapshot['egg_uuid'] ?? null)->firstOrFail();
            $pteroUserId = $this->api->findOrCreateUser($user->name, $user->email);
            $allocation = PterodactylAllocation::query()->where('pterodactyl_id', $order->allocation_id)->firstOrFail();
            $variables = [];

            foreach (data_get($egg->config, 'variables', []) as $variable) {
                $attributes = $variable['attributes'] ?? [];
                $key = $attributes['env_variable'] ?? null;
                if (is_string($key) && $key !== '') {
                    $variables[$key] = $attributes['default_value'] ?? '';
                }
            }

            $variables = array_replace($variables, $snapshot['environment'] ?? []);
            // external_id is the idempotency key: recover a server created by a
            // previous request whose HTTP response was lost before retrying creation.
            $server = $this->api->findServerByExternalId($order->uuid);

            if (! $server) {
                $server = $this->api->createServer([
                'external_id' => $order->uuid,
                'name' => $order->server_name,
                'user' => $pteroUserId,
                'egg' => (int) $egg->pterodactyl_id,
                'docker_image' => ($snapshot['docker_image'] ?? null) ?: $egg->docker_image,
                'startup' => ($snapshot['startup'] ?? null) ?: $egg->startup,
                'environment' => $variables,
                'limits' => [
                    'memory' => (int) ($snapshot['ram_mb'] ?? 0),
                    'swap' => 0,
                    'disk' => (int) ($snapshot['disk_mb'] ?? 0),
                    'io' => (int) ($snapshot['io_weight'] ?? 500),
                    'cpu' => (int) ($snapshot['cpu_percent'] ?? 0),
                    'oom_disabled' => false,
                ],
                'feature_limits' => [
                    'databases' => (int) ($snapshot['database_limit'] ?? 0),
                    'allocations' => (int) ($snapshot['allocation_limit'] ?? 1),
                    'backups' => (int) ($snapshot['backup_limit'] ?? 0),
                ],
                'allocation' => ['default' => (int) $allocation->pterodactyl_id],
                'start_on_completion' => true,
                ]);
            }

            if (empty($server['id']) || empty($server['identifier'])) {
                throw new \RuntimeException('Pterodactyl tidak mengembalikan identitas server yang valid.');
            }

            $createdServerId = (int) $server['id'];

            $order->forceFill([
                'pterodactyl_server_id' => $createdServerId,
                'server_identifier' => $server['identifier'],
                'status' => 'active',
                'expires_at' => $this->expiryFor($order->billing_period),
                'provisioning_error' => null,
            ])->save();

            AdminAuditLog::record('hosting_order.provisioned', $order, [
                'customer_id' => $user->id,
                'product_id' => $order->product_id,
                'node_id' => $allocation->node_pterodactyl_id,
                'allocation_id' => $allocation->pterodactyl_id,
                'pterodactyl_server_id' => $createdServerId,
            ]);

            $user->notify(new \App\Notifications\AccountActivityNotification([
                'title' => 'Server berhasil dibuat',
                'message' => 'Server '.$order->server_name.' berhasil diprovisioning dan siap digunakan.',
                'url' => route('orders.show', $order),
                'order_id' => $order->id,
                'status' => 'success',
            ]));

            return $order->refresh();
        } catch (Throwable $exception) {
            // A create request may have succeeded remotely even when the response
            // timed out. Never refund until the external_id lookup is confirmed.
            try {
                $recoveredServer = $this->api->findServerByExternalId($order->uuid);

                if (is_array($recoveredServer) && ! empty($recoveredServer['id']) && ! empty($recoveredServer['identifier'])) {
                    $order->forceFill([
                        'pterodactyl_server_id' => (int) $recoveredServer['id'],
                        'server_identifier' => $recoveredServer['identifier'],
                        'status' => 'active',
                        'expires_at' => $this->expiryFor($order->billing_period),
                        'provisioning_error' => null,
                    ])->save();

                    AdminAuditLog::record('hosting_order.provisioning_recovered', $order, [
                        'pterodactyl_server_id' => (int) $recoveredServer['id'],
                        'external_id' => $order->uuid,
                    ]);

                    $user->notify(new \App\Notifications\\AccountActivityNotification([
                        'title' => 'Server berhasil dibuat',
                        'message' => 'Server '.$order->server_name.' berhasil diverifikasi di Pterodactyl setelah koneksi terputus.',
                        'url' => route('orders.show', $order),
                        'order_id' => $order->id,
                        'status' => 'success',
                    ]));

                    return $order->refresh();
                }
            } catch (Throwable $reconciliationException) {
                // The remote outcome is unknown. Keep the debit and allocation
                // reservation intact for safe admin reconciliation; do not refund.
                $order->forceFill([
                    'provisioning_error' => mb_substr(
                        'Status provisioning belum dapat dipastikan. Periksa Pterodactyl berdasarkan external_id '.$order->uuid.'. Detail: '.$reconciliationException->getMessage(),
                        0,
                        4000
                    ),
                ])->save();

                AdminAuditLog::record('hosting_order.provisioning_reconciliation_required', $order, [
                    'external_id' => $order->uuid,
                    'error' => mb_substr($reconciliationException->getMessage(), 0, 500),
                ]);

                throw ValidationException::withMessages([
                    'provisioning' => 'Status server belum dapat dipastikan karena API Pterodactyl tidak dapat diverifikasi. Saldo belum dikembalikan untuk menghindari server tanpa tagihan. Hubungi admin untuk rekonsiliasi.',
                ]);
            }

            // A successful empty lookup immediately after a 5xx/transport
            // failure is not proof that the create request did not commit remotely.
            // Leave the order reserved; the scheduled recovery command rechecks it
            // after the consistency window before deciding whether to refund.
            $ambiguousRemoteFailure = $exception instanceof \\Illuminate\\Http\\Client\\ConnectionException
                || ($exception instanceof \\Illuminate\\Http\\Client\\RequestException
                    && $exception->response?->serverError());

            if ($ambiguousRemoteFailure) {
                $order->forceFill([
                    'provisioning_error' => mb_substr(
                        'Pterodactyl menerima atau mungkin menerima permintaan create tetapi respons tidak pasti. Order menunggu rekonsiliasi otomatis. External ID: '.$order->uuid.'. Detail: '.$exception->getMessage(),
                        0,
                        4000
                    ),
                ])->save();

                AdminAuditLog::record('hosting_order.provisioning_reconciliation_required', $order, [
                    'external_id' => $order->uuid,
                    'error' => mb_substr($exception->getMessage(), 0, 500),
                ]);

                throw ValidationException::withMessages([
                    'provisioning' => 'Respons Pterodactyl tidak pasti. Saldo dan Allocation tetap ditahan sementara sistem memeriksa ulang server secara otomatis. Jangan melakukan pembelian ulang.',
                ]);
            }

            if ($createdServerId) {
                try {
                    $this->api->deleteServer($createdServerId);
                } catch (Throwable) {
                    // Leave the failed order visible for admin reconciliation.
                }
            }

            DB::transaction(function () use ($order, $user, $exception): void {
                $locked = HostingOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                if ($locked->status === 'active') {
                    return;
                }

                $this->wallet->credit(
                    $user,
                    (int) $locked->amount,
                    'hosting-order-refund-'.$locked->uuid,
                    'Refund otomatis karena provisioning gagal',
                    'hosting_order',
                    $locked->id,
                );

                $locked->forceFill([
                    'status' => 'failed',
                    'allocation_id' => null,
                    'provisioning_error' => mb_substr($exception->getMessage(), 0, 4000),
                ])->save();

                $product = Product::withTrashed()->whereKey($locked->product_id)->lockForUpdate()->first();
                if ($product && $product->stock !== null) {
                    $product->increment('stock');
                }

                $user->notify(new \App\Notifications\AccountActivityNotification([
                    'title' => 'Provisioning gagal',
                    'message' => 'Pembuatan server '.$locked->server_name.' gagal. Saldo sudah dikembalikan otomatis.',
                    'url' => route('orders.show', $locked),
                    'order_id' => $locked->id,
                    'status' => 'danger',
                ]));

                AdminAuditLog::record('hosting_order.provision_failed', $locked, [
                    'customer_id' => $user->id,
                    'error' => mb_substr($exception->getMessage(), 0, 500),
                ]);
            }, 3);

            throw ValidationException::withMessages([
                'provisioning' => 'Provisioning gagal. Saldo sudah dikembalikan otomatis. Detail: '.$exception->getMessage(),
            ]);
        }
    }

    private function selectAllocation(array $allowedNodeIds, int $requiredMemoryMb = 0, int $requiredDiskMb = 0): ?PterodactylAllocation
    {
        $nodes = PterodactylNode::query()
            ->whereIn('pterodactyl_id', $allowedNodeIds)
            ->where('is_available', true)
            ->where('maintenance_mode', false)
            ->lockForUpdate()
            ->get();

        if ($nodes->isEmpty()) {
            return null;
        }

        $nodesById = $nodes->keyBy('pterodactyl_id');
        $loads = [];
        $orders = HostingOrder::query()
            ->with(['allocation', 'product'])
            ->whereNotNull('allocation_id')
            ->whereIn('status', ['queued', 'provisioning', 'active', 'suspended'])
            ->get();

        foreach ($orders as $existingOrder) {
            $nodeId = $existingOrder->allocation?->node_pterodactyl_id;
            if (! $nodeId) {
                continue;
            }

            $node = $nodesById->get($nodeId);
            if (! $node) {
                continue;
            }

            $snapshot = $existingOrder->product_snapshot ?? [];
            $loads[$nodeId]['memory'] = ($loads[$nodeId]['memory'] ?? 0)
                + $this->resourceReservation((int) ($snapshot['ram_mb'] ?? $existingOrder->product?->ram_mb ?? 0), (int) $node->memory_mb);
            $loads[$nodeId]['disk'] = ($loads[$nodeId]['disk'] ?? 0)
                + $this->resourceReservation((int) ($snapshot['disk_mb'] ?? $existingOrder->product?->disk_mb ?? 0), (int) $node->disk_mb);
        }

        $orderedNodes = $nodes->sort(function (PterodactylNode $left, PterodactylNode $right) use ($loads): int {
            $leftMemory = (int) ($loads[$left->pterodactyl_id]['memory'] ?? 0) + (int) $left->external_used_memory_mb;
            $leftDisk = (int) ($loads[$left->pterodactyl_id]['disk'] ?? 0) + (int) $left->external_used_disk_mb;
            $rightMemory = (int) ($loads[$right->pterodactyl_id]['memory'] ?? 0) + (int) $right->external_used_memory_mb;
            $rightDisk = (int) ($loads[$right->pterodactyl_id]['disk'] ?? 0) + (int) $right->external_used_disk_mb;
            $leftRatio = max(
                $left->memory_mb > 0 ? $leftMemory / $left->memory_mb : 0,
                $left->disk_mb > 0 ? $leftDisk / $left->disk_mb : 0
            );
            $rightRatio = max(
                $right->memory_mb > 0 ? $rightMemory / $right->memory_mb : 0,
                $right->disk_mb > 0 ? $rightDisk / $right->disk_mb : 0
            );

            return ((int) $right->priority <=> (int) $left->priority) ?: ($leftRatio <=> $rightRatio);
        });

        foreach ($orderedNodes as $node) {
            // Capacity-aware placement cannot safely use Nodes with unknown limits.
            if ($node->memory_mb <= 0 || $node->disk_mb <= 0 || ! $this->hasFreshExternalUsage($node)) {
                continue;
            }

            $usedMemory = (int) (($loads[$node->pterodactyl_id]['memory'] ?? 0) + (int) $node->external_used_memory_mb);
            $usedDisk = (int) (($loads[$node->pterodactyl_id]['disk'] ?? 0) + (int) $node->external_used_disk_mb);
            $nodeRequiredMemory = $this->resourceReservation($requiredMemoryMb, (int) $node->memory_mb);
            $nodeRequiredDisk = $this->resourceReservation($requiredDiskMb, (int) $node->disk_mb);

            if ($usedMemory + $nodeRequiredMemory > $node->memory_mb
                || $usedDisk + $nodeRequiredDisk > $node->disk_mb) {
                continue;
            }

            $allocation = PterodactylAllocation::query()
                ->where('node_pterodactyl_id', $node->pterodactyl_id)
                ->where('is_available', true)
                ->where('is_assigned', false)
                ->whereNotIn('pterodactyl_id', HostingOrder::query()
                    ->whereNotNull('allocation_id')
                    ->whereIn('status', ['queued', 'provisioning', 'active', 'suspended'])
                    ->select('allocation_id'))
                ->orderBy('port')
                ->lockForUpdate()
                ->first();

            if ($allocation) {
                return $allocation;
            }
        }

        return null;
    }

    private function nodeHasCapacity(int $nodeId, int $excludeOrderId, int $requiredMemoryMb, int $requiredDiskMb): bool
    {
        $node = PterodactylNode::query()
            ->where('pterodactyl_id', $nodeId)
            ->where('is_available', true)
            ->where('maintenance_mode', false)
            ->lockForUpdate()
            ->first();

        if (! $node || $node->memory_mb <= 0 || $node->disk_mb <= 0 || ! $this->hasFreshExternalUsage($node)) {
            return false;
        }

        $usedMemory = 0;
        $usedDisk = 0;
        $orders = HostingOrder::query()
            ->with(['allocation', 'product'])
            ->where('id', '!=', $excludeOrderId)
            ->whereNotNull('allocation_id')
            ->whereIn('status', ['queued', 'provisioning', 'active', 'suspended'])
            ->get();

        foreach ($orders as $existingOrder) {
            if ((int) ($existingOrder->allocation?->node_pterodactyl_id ?? 0) !== $nodeId) {
                continue;
            }

            $snapshot = $existingOrder->product_snapshot ?? [];
            $usedMemory += $this->resourceReservation((int) ($snapshot['ram_mb'] ?? $existingOrder->product?->ram_mb ?? 0), (int) $node->memory_mb);
            $usedDisk += $this->resourceReservation((int) ($snapshot['disk_mb'] ?? $existingOrder->product?->disk_mb ?? 0), (int) $node->disk_mb);
        }

        $requiredMemory = $this->resourceReservation($requiredMemoryMb, (int) $node->memory_mb);
        $requiredDisk = $this->resourceReservation($requiredDiskMb, (int) $node->disk_mb);

        return (int) $node->external_used_memory_mb + $usedMemory + $requiredMemory <= $node->memory_mb
            && (int) $node->external_used_disk_mb + $usedDisk + $requiredDisk <= $node->disk_mb;
    }

    private function hasFreshExternalUsage(PterodactylNode $node): bool
    {
        return $node->external_usage_synced_at !== null
            && $node->external_usage_synced_at->greaterThanOrEqualTo(now()->subMinutes(10));
    }

    private function resourceReservation(int $configuredLimit, int $nodeCapacity): int
    {
        // Pterodactyl interprets 0 as unlimited. Reserve the full Node capacity
        // so unlimited products cannot silently bypass capacity-aware placement.
        return $configuredLimit > 0 ? $configuredLimit : max(0, $nodeCapacity);
    }

    private function snapshotFor(Product $product): array
    {
        return [
            'name' => $product->name,
            'price' => (int) $product->price,
            'billing_period' => $product->billing_period,
            'ram_mb' => (int) $product->ram_mb,
            'disk_mb' => (int) $product->disk_mb,
            'cpu_percent' => (int) $product->cpu_percent,
            'io_weight' => (int) $product->io_weight,
            'backup_limit' => (int) $product->backup_limit,
            'database_limit' => (int) $product->database_limit,
            'allocation_limit' => (int) $product->allocation_limit,
            'egg_uuid' => $product->egg_uuid,
            'docker_image' => $product->docker_image,
            'startup' => $product->startup,
            'environment' => $product->environment ?? [],
            'feature_flags' => $product->feature_flags ?? [],
            'allowed_node_ids' => array_values(array_unique(array_map('intval', $product->allowed_node_ids ?? []))),
        ];
    }

    private function expiryFor(string $period): mixed
    {
        return match ($period) {
            'hourly' => now()->addHour(),
            'daily' => now()->addDay(),
            'weekly' => now()->addWeek(),
            'monthly' => now()->addMonth(),
            'yearly' => now()->addYear(),
            default => null,
        };
    }
}

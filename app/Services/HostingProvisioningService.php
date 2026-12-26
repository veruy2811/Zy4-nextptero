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

            $allowedNodeIds = array_values(array_unique(array_map('intval', $lockedProduct->allowed_node_ids ?? [])));
            if ($allowedNodeIds === []) {
                throw ValidationException::withMessages(['product' => 'Admin belum mengizinkan Node untuk paket ini.']);
            }

            $eligibleNodeIds = PterodactylNode::query()
                ->whereIn('pterodactyl_id', $allowedNodeIds)
                ->where('is_available', true)
                ->where('maintenance_mode', false)
                ->pluck('pterodactyl_id')
                ->all();

            if ($eligibleNodeIds === []) {
                throw ValidationException::withMessages(['allocation' => 'Tidak ada Node aktif yang diizinkan admin.']);
            }

            $allocation = PterodactylAllocation::query()
                ->join('pterodactyl_nodes', 'pterodactyl_nodes.pterodactyl_id', '=', 'pterodactyl_allocations.node_pterodactyl_id')
                ->whereIn('pterodactyl_allocations.node_pterodactyl_id', $eligibleNodeIds)
                ->where('pterodactyl_allocations.is_available', true)
                ->where('pterodactyl_allocations.is_assigned', false)
                ->whereNotIn('pterodactyl_allocations.pterodactyl_id', HostingOrder::query()
                    ->whereNotNull('allocation_id')
                    ->whereIn('status', ['queued', 'provisioning', 'active', 'suspended'])
                    ->select('allocation_id'))
                ->select('pterodactyl_allocations.*')
                ->orderByDesc('pterodactyl_nodes.priority')
                ->orderBy('pterodactyl_allocations.port')
                ->lockForUpdate()
                ->first();

            $order = HostingOrder::create([
                'uuid' => (string) Str::uuid(),
                'user_id' => $user->id,
                'product_id' => $lockedProduct->id,
                'allocation_id' => $allocation?->pterodactyl_id,
                'server_name' => trim($serverName),
                'amount' => (int) $lockedProduct->price,
                'billing_period' => $lockedProduct->billing_period,
                'status' => $allocation ? 'provisioning' : 'queued',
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

            $product = Product::query()->whereKey($locked->product_id)->first();
            if (! $product || ! $product->is_active) {
                return null;
            }

            $reservedIds = HostingOrder::query()
                ->where('id', '!=', $locked->id)
                ->whereNotNull('allocation_id')
                ->whereIn('status', ['queued', 'provisioning', 'active', 'suspended'])
                ->select('allocation_id');

            if ($locked->allocation_id) {
                // An admin may explicitly override the product Node allowlist for this order.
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
            } else {
                $allowedNodeIds = array_values(array_unique(array_map('intval', $product->allowed_node_ids ?? [])));
                if ($allowedNodeIds === []) {
                    return null;
                }

                $eligibleNodeIds = PterodactylNode::query()
                    ->whereIn('pterodactyl_id', $allowedNodeIds)
                    ->where('is_available', true)
                    ->where('maintenance_mode', false)
                    ->pluck('pterodactyl_id')
                    ->all();

                if ($eligibleNodeIds === []) {
                    return null;
                }

                $allocation = PterodactylAllocation::query()
                    ->join('pterodactyl_nodes', 'pterodactyl_nodes.pterodactyl_id', '=', 'pterodactyl_allocations.node_pterodactyl_id')
                    ->whereIn('pterodactyl_allocations.node_pterodactyl_id', $eligibleNodeIds)
                    ->where('pterodactyl_allocations.is_available', true)
                    ->where('pterodactyl_allocations.is_assigned', false)
                    ->whereNotIn('pterodactyl_allocations.pterodactyl_id', $reservedIds)
                    ->select('pterodactyl_allocations.*')
                    ->orderByDesc('pterodactyl_nodes.priority')
                    ->orderBy('pterodactyl_allocations.port')
                    ->lockForUpdate()
                    ->first();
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
            $product = $order->product;
            $egg = PterodactylEgg::query()->where('uuid', $product->egg_uuid)->firstOrFail();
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

            $variables = array_replace($variables, $product->environment ?? []);
            $server = $this->api->createServer([
                'external_id' => $order->uuid,
                'name' => $order->server_name,
                'user' => $pteroUserId,
                'egg' => (int) $egg->pterodactyl_id,
                'docker_image' => $product->docker_image ?: $egg->docker_image,
                'startup' => $product->startup ?: $egg->startup,
                'environment' => $variables,
                'limits' => [
                    'memory' => (int) $product->ram_mb,
                    'swap' => 0,
                    'disk' => (int) $product->disk_mb,
                    'io' => (int) $product->io_weight,
                    'cpu' => (int) $product->cpu_percent,
                    'oom_disabled' => false,
                ],
                'feature_limits' => [
                    'databases' => (int) $product->database_limit,
                    'allocations' => (int) $product->allocation_limit,
                    'backups' => (int) $product->backup_limit,
                ],
                'allocation' => ['default' => (int) $allocation->pterodactyl_id],
                'start_on_completion' => true,
            ]);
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
                'product_id' => $product->id,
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

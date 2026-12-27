<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HostingOrder;
use App\Models\PterodactylEgg;
use App\Models\PterodactylAllocation;
use Illuminate\Support\Facades\DB;
use App\Models\AdminAuditLog;
use App\Services\PterodactylApi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Crypt;

class HostingOrderController extends Controller
{
    public function index(Request $request): View
    {
        $query = HostingOrder::query()->with(['user', 'product'])->latest();
        if ($request->filled('status') && in_array($request->string('status')->toString(), ['queued', 'provisioning', 'active', 'suspended', 'failed'], true)) {
            $query->where('status', $request->string('status')->toString());
        }

        return view('admin.orders.index', ['orders' => $query->paginate(25)->withQueryString()]);
    }

    public function suspend(HostingOrder $order, PterodactylApi $api): RedirectResponse
    {
        abort_unless($order->status === 'active' && $order->pterodactyl_server_id, 422);
        $api->suspendServer((int) $order->pterodactyl_server_id);
        $order->forceFill(['status' => 'suspended'])->save();
        AdminAuditLog::record('hosting_order.admin_suspended', $order, ['server_id' => $order->pterodactyl_server_id]);
        $order->user?->notify(new \App\Notifications\AccountActivityNotification([
            'title' => 'Server disuspend oleh admin',
            'message' => 'Server '.$order->server_name.' sementara disuspend oleh admin.',
            'url' => route('orders.show', $order),
            'order_id' => $order->id,
            'status' => 'warning',
        ]));

        return back()->with('status', 'Server berhasil disuspend.');
    }

    public function unsuspend(HostingOrder $order, PterodactylApi $api): RedirectResponse
    {
        abort_unless($order->status === 'suspended' && $order->pterodactyl_server_id, 422);
        abort_if($order->expires_at && $order->expires_at->isPast(), 422, 'Masa aktif sudah habis. Pelanggan harus memperpanjang terlebih dahulu.');
        $api->unsuspendServer((int) $order->pterodactyl_server_id);
        $order->forceFill(['status' => 'active'])->save();
        AdminAuditLog::record('hosting_order.admin_unsuspended', $order, ['server_id' => $order->pterodactyl_server_id]);
        $order->user?->notify(new \App\Notifications\AccountActivityNotification([
            'title' => 'Server diaktifkan admin',
            'message' => 'Server '.$order->server_name.' sudah diaktifkan kembali.',
            'url' => route('orders.show', $order),
            'order_id' => $order->id,
            'status' => 'success',
        ]));

        return back()->with('status', 'Server berhasil diaktifkan kembali.');
    }

    public function assignAllocation(Request $request, HostingOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'allocation_id' => ['required', 'integer', 'exists:pterodactyl_allocations,pterodactyl_id'],
            'environment' => ['nullable', 'array'],
        ]);

        $allocation = DB::transaction(function () use ($order, $data): PterodactylAllocation {
            $lockedOrder = HostingOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedOrder->status === 'queued', 422, 'Hanya pesanan antrean yang dapat diberi Allocation manual.');
            $snapshot = $lockedOrder->product_snapshot ?? [];
            $resolvedEnvironment = $this->resolveEggEnvironment($lockedOrder, $data['environment'] ?? []);
            $allowedNodeIds = array_values(array_unique(array_map(
                'intval',
                $snapshot['allowed_node_ids'] ?? $lockedOrder->product?->allowed_node_ids ?? []
            )));
            abort_if($allowedNodeIds === [], 422, 'Produk belum memiliki Node yang diizinkan.');

            $selected = PterodactylAllocation::query()
                ->join('pterodactyl_nodes', 'pterodactyl_nodes.pterodactyl_id', '=', 'pterodactyl_allocations.node_pterodactyl_id')
                ->where('pterodactyl_allocations.pterodactyl_id', (int) $data['allocation_id'])
                ->whereIn('pterodactyl_allocations.node_pterodactyl_id', $allowedNodeIds)
                ->where('pterodactyl_allocations.is_available', true)
                ->where('pterodactyl_allocations.is_assigned', false)
                ->where('pterodactyl_nodes.is_available', true)
                ->where('pterodactyl_nodes.maintenance_mode', false)
                ->whereNotIn('pterodactyl_allocations.pterodactyl_id', HostingOrder::query()
                    ->where('id', '!=', $lockedOrder->id)
                    ->whereNotNull('allocation_id')
                    ->whereIn('status', ['queued', 'provisioning', 'active', 'suspended'])
                    ->select('allocation_id'))
                ->select('pterodactyl_allocations.*')
                ->lockForUpdate()
                ->first();

            abort_unless($selected, 422, 'Allocation sudah dipakai atau Node sedang tidak tersedia.');

            $snapshot['environment'] = $resolvedEnvironment;
            $lockedOrder->forceFill([
                'allocation_id' => $selected->pterodactyl_id,
                'product_snapshot' => array_merge($snapshot, [\n                    'environment_encrypted' => array_map(\n                        fn (string $value): string => Crypt::encryptString($value),\n                        $resolvedEnvironment\n                    ),\n                ]),
                'provisioning_error' => null,
            ])->save();

            return $selected;
        }, 3);

        $allowedNodeIds = array_values(array_unique(array_map(
            'intval',
            data_get($order->product_snapshot, 'allowed_node_ids', $order->product?->allowed_node_ids ?? [])
        )));

        AdminAuditLog::record('hosting_order.allocation_manually_assigned', $order, [
            'allocation_id' => $allocation->pterodactyl_id,
            'node_id' => $allocation->node_pterodactyl_id,
            'outside_product_allowlist' => ! in_array((int) $allocation->node_pterodactyl_id, $allowedNodeIds, true),
        ]);

        $order->user?->notify(new \App\Notifications\AccountActivityNotification([
            'title' => 'Allocation pesanan ditetapkan',
            'message' => 'Admin telah menetapkan lokasi server. Sistem akan melanjutkan provisioning otomatis.',
            'url' => route('orders.show', $order),
            'order_id' => $order->id,
            'status' => 'info',
        ]));

        return back()->with('status', 'Allocation berhasil ditetapkan. Worker antrean akan melanjutkan provisioning otomatis.');
    }

    public function show(HostingOrder $order): View
    {
        $snapshot = $order->product_snapshot ?? [];
        $allowedNodeIds = array_values(array_unique(array_map(
            'intval',
            $snapshot['allowed_node_ids'] ?? $order->product?->allowed_node_ids ?? []
        )));
        $availableAllocations = PterodactylAllocation::query()
            ->whereIn('pterodactyl_allocations.node_pterodactyl_id', $allowedNodeIds)
            ->join('pterodactyl_nodes', 'pterodactyl_nodes.pterodactyl_id', '=', 'pterodactyl_allocations.node_pterodactyl_id')
            ->where('pterodactyl_allocations.is_available', true)
            ->where('pterodactyl_allocations.is_assigned', false)
            ->where('pterodactyl_nodes.is_available', true)
            ->where('pterodactyl_nodes.maintenance_mode', false)
            ->whereNotIn('pterodactyl_allocations.pterodactyl_id', HostingOrder::query()
                ->where('id', '!=', $order->id)
                ->whereNotNull('allocation_id')
                ->whereIn('status', ['queued', 'provisioning', 'active', 'suspended'])
                ->select('allocation_id'))
            ->select('pterodactyl_allocations.*', 'pterodactyl_nodes.name as node_name')
            ->orderByDesc('pterodactyl_nodes.priority')
            ->orderBy('pterodactyl_nodes.name')
            ->orderBy('pterodactyl_allocations.port')
            ->get();

        return view('admin.orders.show', [
            'order' => $order->load(['user', 'product', 'allocation']),
            'availableAllocations' => $availableAllocations,
            'eggVariables' => $this->eggVariableDefinitions($order),
            'currentEnvironment' => $this->currentEnvironment($order),
        ]);
    }
    private function currentEnvironment(HostingOrder $order): array
    {
        $snapshot = $order->product_snapshot ?? [];
        $environment = $snapshot['environment'] ?? ($order->product?->environment ?? []);

        foreach ($snapshot['environment_encrypted'] ?? [] as $key => $encryptedValue) {
            try {
                $environment[$key] = Crypt::decryptString($encryptedValue);
            } catch (\Throwable) {
                // A corrupt or legacy secret must be re-entered by the administrator.
            }
        }

        return $environment;
    }


    private function eggVariableDefinitions(HostingOrder $order): array
    {
        $snapshot = $order->product_snapshot ?? [];
        $eggUuid = $snapshot['egg_uuid'] ?? $order->product?->egg_uuid;
        $egg = $eggUuid ? PterodactylEgg::query()->where('uuid', $eggUuid)->first() : null;

        return collect(data_get($egg?->config, 'variables', []))
            ->map(fn (array $variable): array => $variable['attributes'] ?? [])
            ->filter(fn (array $attributes): bool => filled($attributes['env_variable'] ?? null)
                && preg_match('/^[A-Z0-9_]+$/', (string) $attributes['env_variable']) === 1)
            ->values()
            ->all();
    }

    private function resolveEggEnvironment(HostingOrder $order, array $submitted): array
    {
        $snapshot = $order->product_snapshot ?? [];
        $existing = $this->currentEnvironment($order);
        $resolved = [];
        $rules = ['environment' => ['nullable', 'array']];

        foreach ($this->eggVariableDefinitions($order) as $attributes) {
            $key = (string) $attributes['env_variable'];
            $default = $attributes['default_value'] ?? '';
            $value = filled($submitted[$key] ?? null) ? $submitted[$key] : ($existing[$key] ?? $default);
            $resolved[$key] = is_scalar($value) ? (string) $value : '';
            $variableRules = is_string($attributes['rules'] ?? null)
                ? array_values(array_filter(explode('|', $attributes['rules'])))
                : ['nullable', 'string'];
            $rules['environment.'.$key] = $variableRules;
        }

        Validator::make(['environment' => $resolved], $rules)->validate();

        return $resolved;
    }

}

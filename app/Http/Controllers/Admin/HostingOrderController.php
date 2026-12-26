<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HostingOrder;
use App\Models\AdminAuditLog;
use App\Services\PterodactylApi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class HostingOrderController extends Controller
{
    public function index(Request $request): View
    {
        $query = HostingOrder::query()->with(['user', 'product'])->latest();
        if ($request->filled('status') && in_array($request->string('status')->toString(), ['provisioning', 'active', 'suspended', 'failed'], true)) {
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

    public function destroy(HostingOrder $order, PterodactylApi $api): RedirectResponse
    {
        abort_unless(in_array($order->status, ['active', 'suspended', 'failed'], true), 422);
        if ($order->pterodactyl_server_id) {
            $api->deleteServer((int) $order->pterodactyl_server_id);
        }
        $oldServerId = $order->pterodactyl_server_id;
        $order->forceFill([
            'status' => 'cancelled',
            'allocation_id' => null,
            'pterodactyl_server_id' => null,
            'server_identifier' => null,
        ])->save();
        AdminAuditLog::record('hosting_order.admin_deleted', $order, ['server_id' => $oldServerId]);
        $order->user?->notify(new \App\Notifications\AccountActivityNotification([
            'title' => 'Server dihapus admin',
            'message' => 'Server '.$order->server_name.' telah dihapus dari hosting.',
            'url' => route('orders.index'),
            'order_id' => $order->id,
            'status' => 'danger',
        ]));

        return redirect()->route('admin.orders.index')->with('status', 'Server berhasil dihapus.');
    }

    public function show(HostingOrder $order): View
    {
        return view('admin.orders.show', ['order' => $order->load(['user', 'product', 'allocation'])]);
    }
}

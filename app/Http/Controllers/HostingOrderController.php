<?php

namespace App\Http\Controllers;

use App\Models\HostingOrder;
use App\Models\Product;
use App\Models\AdminAuditLog;
use App\Services\WalletService;
use Illuminate\Support\Facades\DB;
use App\Services\HostingRenewalService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Contracts\View\View;

class HostingOrderController extends Controller
{
    public function index(): View
    {
        return view('orders.index', [
            'orders' => auth()->user()->hostingOrders()->with('product')->latest()->paginate(15),
        ]);
    }

    public function servers(): View
    {
        return view('orders.servers', [
            'orders' => auth()->user()->hostingOrders()->with('product')->where('status', 'active')->latest()->paginate(15),
        ]);
    }

    public function renew(Request $request, HostingOrder $order, HostingRenewalService $renewals): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 404);
        $validated = $request->validate(['idempotency_key' => ['required', 'uuid']]);
        $renewals->renew($request->user(), $order, $validated['idempotency_key']);
        return redirect()->route('orders.show', $order)->with('status', 'Server berhasil diperpanjang.');
    }

    public function cancelQueued(Request $request, HostingOrder $order, WalletService $wallet): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        DB::transaction(function () use ($request, $order, $wallet): void {
            $locked = HostingOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->user_id === $request->user()->id && $locked->status === 'queued', 422, 'Hanya pesanan yang masih antre yang dapat dibatalkan.');

            $wallet->credit(
                $request->user(),
                (int) $locked->amount,
                'hosting-order-cancel-refund-'.$locked->uuid,
                'Refund pembatalan order antre',
                'hosting_order',
                $locked->id,
            );

            $locked->forceFill(['status' => 'cancelled', 'allocation_id' => null])->save();

            $product = Product::withTrashed()->whereKey($locked->product_id)->lockForUpdate()->first();
            if ($product && $product->stock !== null) {
                $product->increment('stock');
            }

            AdminAuditLog::record('hosting_order.customer_cancelled', $locked, [
                'refund_amount' => (int) $locked->amount,
            ]);

            $request->user()->notify(new \App\Notifications\AccountActivityNotification([
                'title' => 'Pesanan dibatalkan',
                'message' => 'Pesanan '.$locked->server_name.' dibatalkan. Saldo dikembalikan ke wallet.',
                'url' => route('orders.show', $locked),
                'order_id' => $locked->id,
                'status' => 'warning',
            ]));
        }, 3);

        return redirect()->route('orders.show', $order)->with('status', 'Pesanan antre berhasil dibatalkan dan saldo dikembalikan.');
    }

    public function show(HostingOrder $order): View
    {
        abort_unless($order->user_id === auth()->id(), 404);
        return view('orders.show', ['order' => $order->load(['product', 'allocation'])]);
    }
}

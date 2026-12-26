<?php

namespace App\Http\Controllers;

use App\Models\HostingOrder;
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

    public function show(HostingOrder $order): View
    {
        abort_unless($order->user_id === auth()->id(), 404);
        return view('orders.show', ['order' => $order->load(['product', 'allocation'])]);
    }
}

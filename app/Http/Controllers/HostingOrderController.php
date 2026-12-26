<?php

namespace App\Http\Controllers;

use App\Models\HostingOrder;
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

    public function show(HostingOrder $order): View
    {
        abort_unless($order->user_id === auth()->id(), 404);
        return view('orders.show', ['order' => $order->load(['product', 'allocation'])]);
    }
}

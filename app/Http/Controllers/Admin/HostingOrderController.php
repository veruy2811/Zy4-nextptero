<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HostingOrder;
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

    public function show(HostingOrder $order): View
    {
        return view('admin.orders.show', ['order' => $order->load(['user', 'product', 'allocation'])]);
    }
}

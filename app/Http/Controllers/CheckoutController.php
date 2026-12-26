<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\HostingProvisioningService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CheckoutController extends Controller
{
    public function show(Product $product): View
    {
        abort_unless($product->is_active && ($product->stock === null || $product->stock > 0), 404);
        return view('checkout.show', [
            'product' => $product,
            'balance' => (int) (auth()->user()->wallet?->balance ?? 0),
        ]);
    }

    public function store(Request $request, Product $product, HostingProvisioningService $provisioning): RedirectResponse
    {
        abort_unless($product->is_active, 404);
        $validated = $request->validate([
            'server_name' => ['required', 'string', 'min:3', 'max:191', 'regex:/^[A-Za-z0-9][A-Za-z0-9 ._()\-]*$/'],
        ], ['server_name.regex' => 'Nama server hanya boleh berisi huruf, angka, spasi, titik, kurung, underscore, dan tanda hubung.']);

        $order = $provisioning->purchase($request->user(), $product, $validated['server_name']);
        return redirect()->route('orders.show', $order)->with('status', 'Pesanan berhasil dibuat dan menunggu admin memilih Node serta Allocation sebelum server diprovisioning.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\HostingOrder;
use App\Services\PterodactylClientApi;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ServerControlController extends Controller
{
    private function owned(Request $request, HostingOrder $order): void
    {
        abort_unless($order->user_id === $request->user()->id, 404);
        abort_unless($order->status === 'active', 404);
    }

    public function console(Request $request, HostingOrder $order): View
    {
        $this->owned($request, $order);
        abort_unless(filled($request->user()->pterodactyl_client_api_key), 403, 'Hubungkan Client API key terlebih dahulu.');

        return view('orders.console', compact('order'));
    }

    public function websocket(Request $request, HostingOrder $order, PterodactylClientApi $api): JsonResponse
    {
        $this->owned($request, $order);
        return response()->json($api->websocket($request->user(), $order));
    }

    public function details(Request $request, HostingOrder $order, PterodactylClientApi $api): JsonResponse
    {
        $this->owned($request, $order);
        return response()->json($api->serverDetails($request->user(), $order));
    }

    public function resources(Request $request, HostingOrder $order, PterodactylClientApi $api): JsonResponse
    {
        $this->owned($request, $order);
        return response()->json($api->resources($request->user(), $order));
    }

    public function power(Request $request, HostingOrder $order, PterodactylClientApi $api): RedirectResponse
    {
        $this->owned($request, $order);
        $validated = $request->validate(['signal' => ['required', 'in:start,stop,restart,kill']]);
        $api->power($request->user(), $order, $validated['signal']);

        return back()->with('status', 'Perintah power dikirim ke Pterodactyl.');
    }

    public function command(Request $request, HostingOrder $order, PterodactylClientApi $api): RedirectResponse
    {
        $this->owned($request, $order);
        $validated = $request->validate(['command' => ['required', 'string', 'max:500']]);
        $api->command($request->user(), $order, $validated['command']);

        return back()->with('status', 'Command berhasil dikirim ke console.');
    }
}

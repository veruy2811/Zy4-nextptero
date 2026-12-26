<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Order {{ $order->uuid }} — ZY4 Admin</title><style>:root{color-scheme:dark;font-family:Inter,system-ui,sans-serif;background:#080d17;color:#edf4ff}body{margin:0}.top{padding:20px 5%;background:#0b1420;border-bottom:1px solid #203447}.wrap{max-width:800px;margin:36px auto;padding:0 20px}.card{background:#0d1725;border:1px solid #203447;border-radius:14px;padding:22px}.muted{color:#9aadc2}a{color:#67e8f9;text-decoration:none}</style></head><body><header class="top"><a href="{{ route('admin.orders.index') }}">ZY4 ADMIN / PESANAN</a></header><main class="wrap"><h1>{{ $order->server_name }}</h1><section class="card">
@if(session('status'))<p>{{ session('status') }}</p>@endif
@if($errors->any())<p class="muted">{{ $errors->first() }}</p>@endif
<p>Status: {{ $order->status }}</p><p>Customer: {{ $order->user?->name }} ({{ $order->user?->email }})</p><p>Produk: {{ $order->product?->name }}</p><p>Harga: Rp{{ number_format($order->amount,0,',','.') }}</p><p>Order UUID: {{ $order->uuid }}</p><p>Pterodactyl server ID: {{ $order->pterodactyl_server_id ?? '—' }}</p><p>Identifier: {{ $order->server_identifier ?? '—' }}</p><p>Allocation: {{ $order->allocation?->ip }}:{{ $order->allocation?->port }}</p><p>Expired: {{ $order->expires_at?->format('d/m/Y H:i') ?? 'Lifetime / belum tersedia' }}</p>@if($order->provisioning_error)<h3>Provisioning error</h3><pre class="muted">{{ $order->provisioning_error }}</pre>@endif</section>
<section class="card"><h2>Operasi admin</h2>
@if($order->status==='active')
<form method="post" action="{{ route('admin.orders.suspend',$order) }}">@csrf<button type="submit">Suspend server</button></form>
@endif
@if($order->status==='suspended')
<form method="post" action="{{ route('admin.orders.unsuspend',$order) }}">@csrf<button type="submit">Aktifkan kembali</button></form>
@endif
</section></main></body></html>

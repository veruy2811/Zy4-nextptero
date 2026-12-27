<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $order->server_name }} — ZY4</title><style>:root{color-scheme:dark;font-family:Inter,system-ui,sans-serif;background:#080d17;color:#edf4ff}body{margin:0}.top{padding:20px 5%;background:#0b1420;border-bottom:1px solid #203447}.wrap{max-width:760px;margin:36px auto;padding:0 20px}.card{background:#0d1725;border:1px solid #203447;border-radius:14px;padding:22px;margin:14px 0}.muted{color:#9aadc2}a{color:#67e8f9;text-decoration:none}.status{text-transform:uppercase;color:#67e8f9}.btn{padding:11px 16px;background:#0e7490;border:0;border-radius:9px;color:white;cursor:pointer}.error{color:#fda4af}</style></head><body>
@include('partials.customer-sidebar')
<header class="top"><a href="{{ route('panel.dashboard') }}">ZY4 HOSTING</a> · <a href="{{ route('orders.index') }}">Pesanan</a></header><main class="wrap">@if(session('status'))<p>{{ session('status') }}</p>
@endif
@if($errors->any())<p class="error">{{ $errors->first() }}</p>@endif<h1>{{ $order->server_name }}</h1><section class="card"><div class="status">{{ $order->status === 'queued' ? 'Dalam antrean' : $order->status }}</div><p>{{ $order->product?->name ?? 'Produk diarsipkan' }}</p><p class="muted">Order {{ $order->uuid }}</p><p>Harga: Rp{{ number_format($order->amount,0,',','.') }} / {{ $order->billing_period }}</p><p>Server ID: {{ $order->pterodactyl_server_id ?? 'Menunggu' }}</p><p>Identifier: {{ $order->server_identifier ?? 'Menunggu' }}</p><p>Allocation: {{ $order->allocation?->ip }}:{{ $order->allocation?->port }}</p>
@if($order->status==='active' && auth()->user()->pterodactyl_client_api_key)
<section class="card"><h3>Informasi SFTP</h3><p>Host: <strong id="sftp-host">Memuat…</strong></p><p>Port: <strong id="sftp-port">—</strong></p><p>Username: <strong>{{ $order->server_identifier }}</strong></p><p class="muted">Password menggunakan password akun Pterodactyl Anda. Jangan bagikan credential kepada orang lain.</p></section>
<script>
async function loadSftpDetails(){try{const response=await fetch(@json(route('servers.details',$order)),{headers:{'Accept':'application/json'}});if(!response.ok)throw new Error();const data=await response.json();const sftp=data.sftp_details||{};document.getElementById('sftp-host').textContent=sftp.ip||'Tidak tersedia';document.getElementById('sftp-port').textContent=sftp.port||'—';}catch{document.getElementById('sftp-host').textContent='Tidak tersedia';}}
loadSftpDetails();
</script>
<section class="card"><h3>Resource usage</h3><p>Status: <strong id="server-state">Memuat…</strong></p><p>CPU: <strong id="server-cpu">—</strong></p><p>RAM: <strong id="server-memory">—</strong></p><p>Disk: <strong id="server-disk">—</strong></p><p><a href="{{ route('servers.files',$order) }}">Buka file manager →</a></p></section>
<script>
async function refreshServerStats(){try{const response=await fetch(@json(route('servers.resources',$order)),{headers:{'Accept':'application/json'}});if(!response.ok)throw new Error();const data=await response.json();const r=data.resources||{};document.getElementById('server-state').textContent=data.current_state||'unknown';document.getElementById('server-cpu').textContent=Number(r.cpu_absolute||0).toFixed(1)+'%';document.getElementById('server-memory').textContent=(Number(r.memory_bytes||0)/1073741824).toFixed(2)+' GB';document.getElementById('server-disk').textContent=(Number(r.disk_bytes||0)/1073741824).toFixed(2)+' GB';}catch{document.getElementById('server-state').textContent='Tidak tersedia';}}
refreshServerStats();setInterval(refreshServerStats,10000);
</script>
@endif<p>Berakhir: {{ $order->expires_at?->format('d/m/Y H:i') ?? 'Lifetime / tidak kedaluwarsa' }}</p>@if($order->status==='active')
@if(auth()->user()->pterodactyl_client_api_key)
<p><a href="{{ route('servers.console',$order) }}">Console →</a> · <a href="{{ route('servers.files',$order) }}">File manager →</a> · <a href="{{ route('servers.backups',$order) }}">Backup →</a> · <a href="{{ route('servers.databases',$order) }}">Database →</a></p>
@else<p class="muted">Hubungkan <a href="{{ route('client-api-key.show') }}">Client API key</a> untuk mengaktifkan console, file manager, backup, database, dan kontrol server.</p>@endif
@if(auth()->user()->pterodactyl_client_api_key)
<div style="display:flex;gap:8px;flex-wrap:wrap;margin:12px 0">@foreach(['start'=>'Start','restart'=>'Restart','stop'=>'Stop'] as $signal=>$label)<form method="post" action="{{ route('servers.power',$order) }}">@csrf<input type="hidden" name="signal" value="{{ $signal }}"><button class="btn" type="submit">{{ $label }}</button></form>@endforeach</div>
@else<p class="muted">Untuk console dan kontrol server, <a href="{{ route('client-api-key.show') }}">hubungkan Client API key</a> terlebih dahulu.</p>@endif
@endif
@if(in_array($order->status,['active','suspended'],true) && $order->expires_at)<form method="post" action="{{ route('orders.renew',$order) }}">@csrf<input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}"><p class="muted">Perpanjang satu periode {{ $order->billing_period }} dengan harga saat ini Rp{{ number_format($order->product?->price ?? 0,0,',','.') }}.</p><button class="btn" type="submit">Perpanjang server</button></form>
@endif
@if($order->status==='queued')<p class="muted">Pesanan sudah dibayar dan menunggu admin memilih Node serta Allocation. Server baru dibuat setelah admin menetapkan keduanya. Saldo tidak perlu dibayar ulang.</p>@endif
@if($order->status==='failed')<p class="muted">Provisioning gagal; saldo dikembalikan. {{ $order->provisioning_error }}</p>@endif</section>@if($order->status==='queued')
<section class="card"><h3>Pesanan sedang antre</h3><p class="muted">Pesanan menunggu admin memilih Node dan Allocation yang tersedia. Sistem tidak akan memilih keduanya secara otomatis.</p><form method="post" action="{{ route('orders.cancel',$order) }}" onsubmit="return confirm('Batalkan pesanan antre dan kembalikan saldo ke wallet?')">@csrf<button type="submit">Batalkan pesanan dan refund saldo</button></form></section>
@endif
</main></body></html>

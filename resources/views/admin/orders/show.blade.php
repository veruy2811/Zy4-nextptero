<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Order {{ $order->uuid }} — ZY4 Admin</title><style>:root{color-scheme:dark;font-family:Inter,system-ui,sans-serif;background:#080d17;color:#edf4ff}body{margin:0}.top{padding:20px 5%;background:#0b1420;border-bottom:1px solid #203447}.wrap{max-width:800px;margin:36px auto;padding:0 20px}.card{background:#0d1725;border:1px solid #203447;border-radius:14px;padding:22px}.muted{color:#9aadc2}a{color:#67e8f9;text-decoration:none}</style></head><body>
@include('admin.partials.sidebar')

@include('admin.partials.sidebar')
<header class="top"><a href="{{ route('admin.orders.index') }}">ZY4 ADMIN / PESANAN</a></header><main class="wrap"><h1>{{ $order->server_name }}</h1><section class="card">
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
@if($order->status==='queued')
<section class="card">
<h2>Provisioning: Allocation &amp; Egg Variables</h2>
<p class="muted">Pilih Allocation secara manual dari Node yang diizinkan produk. Semua variable berasal dari Egg hasil sinkronisasi. Isi variable wajib sebelum provisioning dijalankan.</p>
<form method="post" action="{{ route('admin.orders.allocation',$order) }}">
@csrf
<label for="allocation_id">Node / Allocation</label>
<select id="allocation_id" name="allocation_id" required style="display:block;width:100%;margin:10px 0;padding:12px;background:#101f30;color:#edf4ff;border:1px solid #36536b;border-radius:8px">
<option value="">Pilih Allocation</option>
@foreach($availableAllocations as $allocation)
<option value="{{ $allocation->pterodactyl_id }}" @selected((int) $order->allocation_id === (int) $allocation->pterodactyl_id)>{{ $allocation->node_name }} — {{ $allocation->ip }}:{{ $allocation->port }} (ID {{ $allocation->pterodactyl_id }})</option>
@endforeach
</select>
@if(count($eggVariables))
<h3>Environment Variables Egg</h3>
@foreach($eggVariables as $variable)
@php
$key = $variable['env_variable'];
$variableRules = (string) ($variable['rules'] ?? '');
$isRequired = in_array('required', explode('|', $variableRules), true);
$isSecret = preg_match('/pass(word)?|secret|token|key/i', $key) === 1;
$currentValue = old('environment.'.$key, $currentEnvironment[$key] ?? ($variable['default_value'] ?? ''));
$hasStoredValue = filled($currentEnvironment[$key] ?? ($variable['default_value'] ?? null));
@endphp
<div style="margin:14px 0">
<label for="env_{{ $key }}">{{ $variable['name'] ?? $key }} ({{ $key }}) @if($isRequired)<strong>· Wajib</strong>@else<strong>· Opsional</strong>@endif</label>
@if(!empty($variable['description']))<p class="muted">{{ $variable['description'] }}</p>@endif
<input id="env_{{ $key }}" name="environment[{{ $key }}]" type="{{ $isSecret ? 'password' : 'text' }}" autocomplete="new-password" @if($isRequired && !$hasStoredValue) required @endif @if(!$isSecret)value="{{ $currentValue }}"@endif placeholder="{{ $isSecret ? ($hasStoredValue ? 'Sudah tersimpan; kosongkan untuk tetap memakai nilai ini' : 'Masukkan nilai rahasia') : 'Masukkan nilai variable' }}" style="display:block;width:100%;box-sizing:border-box;margin-top:6px;padding:11px;background:#101f30;color:#edf4ff;border:1px solid #36536b;border-radius:8px">
</div>
@endforeach
@else
<p class="muted">Egg ini tidak memiliki variable yang tersinkron. Jika Egg seharusnya memiliki variable, jalankan Sinkronkan Egg terlebih dahulu.</p>
@endif
<button type="submit">Simpan Allocation &amp; Variables</button>
</form>
</section>
@endif</section></main></body></html>

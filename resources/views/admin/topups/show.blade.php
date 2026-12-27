<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Review {{ $topup->public_id }} — ZY4 Admin</title><style>
:root{color-scheme:dark;font-family:Inter,system-ui,sans-serif;background:#080d17;color:#edf4ff}body{margin:0}.top{padding:20px 5%;background:#0b1420;border-bottom:1px solid #203447}.brand{color:#67e8f9;font-weight:900}.wrap{max-width:850px;margin:35px auto;padding:0 20px}.card{background:#0d1725;border:1px solid #203447;border-radius:16px;padding:24px;margin:16px 0}.muted{color:#9aadc2}img{max-width:100%;max-height:560px;display:block;margin:15px auto;border-radius:10px;background:white;padding:6px}.btn{background:#0e7490;color:white;border:0;border-radius:8px;padding:12px 16px;cursor:pointer}.danger{background:#9f1239}textarea{width:100%;min-height:90px;background:#101f30;color:#edf4ff;border:1px solid #36536b;border-radius:8px;padding:10px}.error{color:#fda4af}a{color:#67e8f9}
</style></head><body>
@include('admin.partials.sidebar')

@include('admin.partials.sidebar')
<header class="top"><span class="brand">ZY4 / ADMIN</span> · <a href="{{ route('admin.topups.index') }}">Kembali ke daftar</a></header><main class="wrap"><h1>Periksa top up {{ $topup->public_id }}</h1>
@if(session('status'))
<p>{{ session('status') }}</p>
@endif
<div class="card"><p class="muted">REFERENSI PEMBAYARAN</p><strong>{{ $topup->public_id }}</strong><p class="muted">CUSTOMER</p><h2>{{ $topup->user->name }}</h2><p>{{ $topup->user->email }}</p><h2>Rp{{ number_format($topup->amount,0,',','.') }}</h2><p>Status: <strong>{{ strtoupper($topup->status) }}</strong></p><p class="muted">Diajukan {{ $topup->created_at->format('d/m/Y H:i') }}</p><h3>Bukti pembayaran (private)</h3><a href="{{ route('admin.topups.proof',$topup) }}" target="_blank" rel="noopener">Buka gambar bukti asli</a><img src="{{ route('admin.topups.proof',$topup) }}" alt="Bukti transfer"></div>
@if($topup->status==='pending')
<div class="card"><h2>Setujui pembayaran</h2><p class="muted">Saldo pelanggan akan ditambahkan satu kali setelah persetujuan.</p><form method="post" action="{{ route('admin.topups.approve',$topup) }}">@csrf<button class="btn" type="submit" onclick="return confirm('Setujui top up dan tambahkan saldo?')">ACC / Setujui</button></form></div>
<div class="card"><h2>Tolak pembayaran</h2>
@if($errors->any())
<ul class="error">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
@endif
<form method="post" action="{{ route('admin.topups.reject',$topup) }}">@csrf<label>Alasan penolakan (wajib)</label><p><textarea name="admin_note" minlength="5" maxlength="1000" required>{{ old('admin_note') }}</textarea></p><button class="btn danger" type="submit" onclick="return confirm('Tolak permintaan top up ini?')">Tolak pembayaran</button></form></div>
@else
<div class="card"><h2>Sudah direview</h2><p>Admin: {{ $topup->reviewer?->name ?? 'Tidak tersedia' }}</p><p>Waktu: {{ $topup->reviewed_at?->format('d/m/Y H:i') }}</p>
@if($topup->admin_note)
<p>Alasan: {{ $topup->admin_note }}</p>
@endif
@if($topup->transaction_reference)
<p>Referensi wallet: {{ $topup->transaction_reference }}</p>
@endif
</div>
@endif
</main></body></html>

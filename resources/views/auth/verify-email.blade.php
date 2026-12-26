<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Verifikasi Email — ZY4</title><style>
:root{color-scheme:dark;font-family:Inter,system-ui,sans-serif;background:#080d17;color:#edf4ff}*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;background:radial-gradient(ellipse at 50% 0,#123746,transparent 55%),#080d17}.card{width:min(92%,480px);padding:34px;border:1px solid #203447;border-radius:20px;background:#0d1725}h1{margin:8px 0}.muted{color:#9aadc2}button{margin-top:18px;padding:13px 18px;border:0;border-radius:10px;background:#06b6d4;color:#04131b;font-weight:800}.status{color:#67e8f9}.error{color:#fca5a5}a{color:#67e8f9}
</style></head><body><main class="card"><div style="color:#67e8f9;letter-spacing:.16em">ZY4 CONTROL CENTER</div><h1>Verifikasi email</h1><p class="muted">Kami mengirim link verifikasi ke <strong>{{ auth()->user()->email }}</strong>. Verifikasi email sebelum membuka dashboard dan fitur akun.</p>
@if(session('status'))<p class="status">{{ session('status') }}</p>@endif
@if($errors->any())<p class="error">{{ $errors->first() }}</p>@endif
<form method="post" action="{{ route('verification.send') }}">@csrf<button type="submit">Kirim ulang link verifikasi</button></form>
<form method="post" action="{{ route('panel.logout') }}">@csrf<button type="submit" style="background:#1b2b3c;color:#edf4ff">Keluar</button></form></main></body></html>

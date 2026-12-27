<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Profil akun — ZY4</title><style>
:root{color-scheme:dark;font-family:Inter,system-ui,sans-serif;background:#080d17;color:#edf4ff}*{box-sizing:border-box}body{margin:0}.top{padding:20px 5%;background:#0b1420;border-bottom:1px solid #203447}.top a{color:#67e8f9;text-decoration:none}.wrap{max-width:820px;margin:36px auto;padding:0 20px}.card{background:#0d1725;border:1px solid #203447;border-radius:16px;padding:24px;margin:18px 0}.field{display:flex;flex-direction:column;gap:8px;margin:14px 0}input{background:#101f30;color:#edf4ff;border:1px solid #36536b;border-radius:8px;padding:12px;font:inherit;width:100%}.btn{background:#0e7490;color:white;border:0;border-radius:8px;padding:12px 16px;cursor:pointer}.muted{color:#9aadc2}.error{color:#fda4af}.success{color:#86efac}label{font-weight:600}
</style></head><body>
@include('partials.customer-sidebar')
<header class="top"><a href="{{ route('panel.dashboard') }}">ZY4 HOSTING</a> · <a href="{{ route('panel.dashboard') }}">Dashboard</a></header><main class="wrap"><h1>Pengaturan akun</h1><p class="muted">Kelola identitas login dan keamanan akun ZY4 Anda.</p>
@if(session('status'))<p class="success">{{ session('status') }}</p>@endif
@if(session('password_status'))<p class="success">{{ session('password_status') }}</p>@endif
@if($errors->any())<ul class="error">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
<section class="card"><h2>Informasi profil</h2><form method="post" action="{{ route('profile.update') }}">@csrf @method('PUT')
<div class="field"><label for="name">Nama</label><input id="name" name="name" value="{{ old('name',$user->name) }}" maxlength="100" required></div>
<div class="field"><label for="email">Alamat email</label><input id="email" name="email" type="email" value="{{ old('email',$user->email) }}" maxlength="190" required></div>
<div class="field"><label for="profile_current_password">Password saat ini (wajib jika mengubah email)</label><input id="profile_current_password" name="current_password" type="password" autocomplete="current-password"></div>
<p class="muted">Status email: {{ $user->hasVerifiedEmail() ? 'Terverifikasi' : 'Belum terverifikasi' }}. Mengubah email akan meminta verifikasi ulang.</p>
<button class="btn" type="submit">Simpan profil</button></form></section>
<section class="card"><h2>Ubah password</h2><form method="post" action="{{ route('profile.password') }}">@csrf @method('PUT')
<div class="field"><label for="current_password">Password saat ini</label><input id="current_password" name="current_password" type="password" autocomplete="current-password" required></div>
<div class="field"><label for="password">Password baru</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="12" required><small class="muted">Minimal 12 karakter.</small></div>
<div class="field"><label for="password_confirmation">Ulangi password baru</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" required></div>
<button class="btn" type="submit">Ubah password</button></form></section>
</main></body></html>

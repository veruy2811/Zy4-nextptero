<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pengaturan umum — ZY4</title>
<style>:root{color-scheme:dark;font-family:Inter,system-ui,sans-serif;background:#080d17;color:#edf4ff}body{margin:0}.top{padding:20px 5%;background:#0b1420;border-bottom:1px solid #203447}.wrap{max-width:850px;margin:36px auto;padding:0 20px}.card{background:#0d1725;border:1px solid #203447;border-radius:16px;padding:24px}.field{display:flex;flex-direction:column;gap:8px;margin:16px 0}input{background:#101f30;color:#edf4ff;border:1px solid #36536b;border-radius:8px;padding:12px;font:inherit}.btn{background:#0e7490;color:white;border:0;border-radius:8px;padding:12px 18px}.muted{color:#9aadc2}a{color:#67e8f9}</style></head>
<body>
@include('admin.partials.sidebar')

@include('admin.partials.sidebar')
<header class="top"><a href="{{ route('panel.dashboard') }}">ZY4 ADMIN</a> · PENGATURAN UMUM</header><main class="wrap"><h1>Pengaturan umum</h1><p class="muted">Atur identitas storefront, informasi bantuan, dan pendaftaran pelanggan.</p>
@if(session('status'))<p>{{ session('status') }}</p>@endif
@if($errors->any())<p class="muted">{{ $errors->first() }}</p>@endif
<form class="card" method="post" action="{{ route('admin.settings.general.update') }}">@csrf @method('PUT')
<div class="field"><label>Nama storefront</label><input name="store_name" maxlength="100" required value="{{ old('store_name',$settings['store_name']) }}"></div>
<div class="field"><label>Tagline landing page</label><input name="store_tagline" maxlength="180" required value="{{ old('store_tagline',$settings['store_tagline']) }}"></div>
<div class="field"><label>Email support</label><input type="email" name="support_email" value="{{ old('support_email',$settings['support_email']) }}"></div>
<div class="field"><label>URL support</label><input type="url" name="support_url" value="{{ old('support_url',$settings['support_url']) }}"></div>
<div class="field"><label><input type="checkbox" name="registration_enabled" value="1" @checked(old('registration_enabled',$settings['registration_enabled']))> Izinkan pendaftaran pelanggan baru</label></div>
<button class="btn" type="submit">Simpan pengaturan</button></form></main></body></html>

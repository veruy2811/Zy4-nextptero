<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ config('app.name', 'ZY4 Hosting') }} — Dashboard</title>
<style>
:root{color-scheme:dark;font-family:Inter,ui-sans-serif,system-ui,sans-serif;background:#080d18;color:#eef5ff}*{box-sizing:border-box}body{margin:0;min-height:100vh;background:#080d18;color:#eef5ff}.top{display:flex;align-items:center;justify-content:space-between}.top-title{font-size:13px;color:#9aabc0}.top-title strong{display:block;color:#eef5ff;font-size:15px;margin-bottom:3px}.top a{color:#65d9eb;text-decoration:none}.wrap{max-width:1440px;margin:0 auto;padding:38px clamp(18px,4vw,48px)}.eyebrow{font-size:11px;font-weight:800;letter-spacing:.18em;color:#69ddec}.hero{position:relative;overflow:hidden;padding:34px;border:1px solid #244156;border-radius:22px;background:linear-gradient(115deg,rgba(8,145,178,.18),rgba(79,70,229,.10) 60%,rgba(14,23,38,.96)),#0e1726}.hero:after{content:"";position:absolute;width:260px;height:260px;right:-75px;top:-130px;border-radius:50%;border:1px solid rgba(103,232,249,.17);box-shadow:0 0 0 28px rgba(103,232,249,.025),0 0 0 58px rgba(103,232,249,.02)}.hero h1{font-size:clamp(27px,4vw,40px);margin:12px 0 8px;letter-spacing:-.04em}.hero p{color:#a9b9cb;max-width:620px;line-height:1.7;margin:0}.hero-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:24px}.btn{display:inline-flex;align-items:center;justify-content:center;padding:11px 16px;border-radius:10px;background:linear-gradient(135deg,#0891b2,#0e7490);color:white;text-decoration:none;font-size:13px;font-weight:700;border:1px solid #1595ad}.btn.secondary{background:#142438;border-color:#2c435b;color:#d8e8f8}.section-head{display:flex;justify-content:space-between;align-items:end;gap:12px;margin:30px 0 14px}.section-head h2{font-size:17px;margin:0}.section-head p{font-size:12px;color:#8fa2b8;margin:5px 0 0}.stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:15px}.stat{padding:21px;border:1px solid #22364c;border-radius:16px;background:linear-gradient(145deg,#101d2e,#0d1725)}.stat-label{font-size:11px;color:#91a6bd;letter-spacing:.12em;font-weight:700}.stat-value{font-size:27px;font-weight:800;letter-spacing:-.04em;margin:12px 0 5px}.stat-note{font-size:12px;color:#8da1b7}.quick{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:15px}.quick a{display:block;padding:19px;border:1px solid #22364c;border-radius:15px;background:#0e1726;color:#edf5ff;text-decoration:none;transition:.18s}.quick a:hover{transform:translateY(-2px);border-color:#3b8398;background:#112236}.quick .icon{width:36px;height:36px;display:grid;place-items:center;border-radius:11px;background:#14384a;color:#7ce6f2;font-size:18px;margin-bottom:14px}.quick strong{display:block;font-size:14px}.quick small{display:block;color:#8fa2b8;font-size:12px;margin-top:6px;line-height:1.5}.footnote{margin-top:25px;color:#6f849b;font-size:11px}
@media(max-width:800px){.stats,.quick{grid-template-columns:1fr}.hero{padding:25px}.wrap{padding:22px 16px}}
</style>
</head>
<body>
@include('partials.customer-sidebar')
<header class="top"><div class="top-title"><strong>Dashboard</strong>Ringkasan akun dan layanan kamu</div><a href="{{ route('products.index') }}">Jelajahi produk ↗</a></header>
<main class="wrap">
<section class="hero"><div class="eyebrow">ZY4 CLIENT AREA</div><h1>Selamat datang, {{ auth()->user()->name }}.</h1><p>Semua layanan hosting, saldo, dan aktivitas akun kamu bisa dikelola dari satu tempat. Pilih menu di samping untuk mulai.</p><div class="hero-actions"><a class="btn" href="{{ route('products.index') }}">＋ Beli layanan</a><a class="btn secondary" href="{{ route('servers.index') }}">Lihat server saya</a></div></section>
<section class="section-head"><div><h2>Ringkasan akun</h2><p>Status akun dan aktivitas terbaru.</p></div></section>
<section class="stats">
<article class="stat"><div class="stat-label">SALDO WALLET</div><div class="stat-value">Rp{{ number_format((int) (auth()->user()->wallet?->balance ?? 0),0,',','.') }}</div><div class="stat-note"><a href="{{ route('topups.create') }}" style="color:#70deec;text-decoration:none">Tambah saldo →</a></div></article>
<article class="stat"><div class="stat-label">SERVER AKTIF</div><div class="stat-value">{{ \App\Models\HostingOrder::where('user_id',auth()->id())->where('status','active')->count() }}</div><div class="stat-note"><a href="{{ route('servers.index') }}" style="color:#70deec;text-decoration:none">Kelola server →</a></div></article>
<article class="stat"><div class="stat-label">PESANAN</div><div class="stat-value">{{ \App\Models\HostingOrder::where('user_id',auth()->id())->count() }}</div><div class="stat-note"><a href="{{ route('orders.index') }}" style="color:#70deec;text-decoration:none">Lihat riwayat →</a></div></article>
</section>
<section class="section-head"><div><h2>Akses cepat</h2><p>Pintasan ke fitur yang paling sering digunakan.</p></div></section>
<section class="quick">
<a href="{{ route('servers.index') }}"><span class="icon">▣</span><strong>Server saya</strong><small>Pantau server, console, file, backup, dan database.</small></a>
<a href="{{ route('topups.index') }}"><span class="icon">＄</span><strong>Wallet & pembayaran</strong><small>Isi saldo dan lihat riwayat transaksi.</small></a>
<a href="{{ route('profile.show') }}"><span class="icon">♙</span><strong>Pengaturan akun</strong><small>Perbarui profil dan keamanan akun.</small></a>
</section>
<div class="footnote">ZY4 HOSTING · CUSTOMER CONTROL CENTER</div>
</main>
</body></html>
<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Admin Console — ZY4</title>
<style>
:root{color-scheme:dark;font-family:Inter,ui-sans-serif,system-ui,sans-serif;background:#080d18;color:#eef5ff}*{box-sizing:border-box}body{margin:0;min-height:100vh;background:#080d18;color:#eef5ff}.top{display:flex;align-items:center;justify-content:space-between}.top strong{font-size:15px}.top small{display:block;color:#91a6bd;font-size:11px;margin-top:3px}.wrap{max-width:1440px;margin:0 auto;padding:36px clamp(18px,4vw,48px)}.eyebrow{font-size:11px;color:#64d8e8;font-weight:800;letter-spacing:.18em}.hero{padding:30px;border:1px solid #244156;border-radius:20px;background:linear-gradient(115deg,rgba(8,145,178,.17),rgba(79,70,229,.10) 58%,#0e1726)}.hero h1{font-size:clamp(27px,4vw,38px);letter-spacing:-.04em;margin:10px 0}.hero p{color:#a9b9cb;margin:0;line-height:1.7}.stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-top:18px}.stat{padding:20px;border:1px solid #22364c;border-radius:15px;background:linear-gradient(145deg,#101d2e,#0d1725)}.stat small{display:block;color:#91a6bd;font-size:10px;letter-spacing:.13em;font-weight:800}.stat strong{display:block;font-size:29px;letter-spacing:-.04em;margin:11px 0 4px}.stat span{color:#8da1b7;font-size:11px}.columns{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(280px,.8fr);gap:16px;margin-top:22px}.card{padding:20px;border:1px solid #22364c;border-radius:16px;background:#0e1726;margin:0 0 14px}.card-head{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px}.card h2{font-size:15px;margin:0}.card-head a,.link{font-size:12px;color:#69ddec;text-decoration:none}.row-item{display:flex;justify-content:space-between;gap:12px;padding:13px 0;border-top:1px solid #1f3044}.row-item:first-of-type{border-top:0}.row-item strong{font-size:12px;display:block}.row-item small{font-size:11px;color:#8fa2b8;display:block;margin-top:5px}.pill{padding:5px 8px;border-radius:999px;background:#153747;color:#8beafa;font-size:10px;height:max-content}.empty{padding:20px 0;color:#91a6bd;font-size:12px}.quick{display:grid;grid-template-columns:1fr 1fr;gap:10px}.quick a{padding:15px;border:1px solid #263b52;border-radius:12px;background:#101d2d;color:#e9f3ff;text-decoration:none}.quick a:hover{border-color:#43869b}.quick strong{display:block;font-size:12px}.quick small{display:block;color:#91a6bd;font-size:10px;margin-top:5px;line-height:1.5}.foot{font-size:10px;color:#6f849b;margin-top:22px}
@media(max-width:1050px){.stats{grid-template-columns:repeat(2,minmax(0,1fr))}.columns{grid-template-columns:1fr}}@media(max-width:500px){.stats{grid-template-columns:1fr 1fr}.stat{padding:15px}.stat strong{font-size:23px}.hero{padding:22px}.quick{grid-template-columns:1fr}}
</style></head><body>
@include('admin.partials.sidebar')
<header class="top"><div><strong>Admin overview</strong><small>Ringkasan operasional ZY4 Hosting</small></div><a href="{{ route('panel.dashboard') }}" style="color:#69ddec;text-decoration:none;font-size:12px">Buka area pelanggan ↗</a></header>
<main class="wrap">
<section class="hero"><div class="eyebrow">ZY4 CONTROL CENTER</div><h1>Halo, {{ auth()->user()->name }}.</h1><p>Pusat kendali operasional untuk memantau pesanan, pelanggan, katalog, pembayaran, dan integrasi server.</p></section>
<section class="stats">
<article class="stat"><small>PELANGGAN</small><strong>{{ number_format($customerCount) }}</strong><span>Total akun terdaftar</span></article>
<article class="stat"><small>PRODUK</small><strong>{{ number_format($productCount) }}</strong><span>Katalog hosting</span></article>
<article class="stat"><small>ANTREAN PROVISIONING</small><strong>{{ number_format($queuedOrders) }}</strong><span>Menunggu Node & Allocation</span></article>
<article class="stat"><small>PEMBAYARAN TERTUNDA</small><strong>{{ number_format($pendingTopups) }}</strong><span>Top up menunggu review</span></article>
</section>
<section class="columns">
<div class="card"><div class="card-head"><h2>Pesanan terbaru</h2><a href="{{ route('admin.orders.index') }}">Semua pesanan →</a></div>
@forelse($recentOrders as $order)<div class="row-item"><div><strong>{{ $order->server_name }}</strong><small>{{ $order->user?->email ?? 'Customer tidak tersedia' }} · {{ $order->product?->name ?? 'Produk diarsipkan' }} · Rp{{ number_format($order->amount,0,',','.') }}</small></div><span class="pill">{{ strtoupper($order->status) }}</span></div>@empty<div class="empty">Belum ada pesanan hosting.</div>@endforelse
</div>
<div>
<section class="card"><div class="card-head"><h2>Review pembayaran</h2><a href="{{ route('admin.topups.index') }}">Buka →</a></div>
@forelse($recentTopups as $topup)<div class="row-item"><div><strong>{{ $topup->user?->name ?? 'Customer' }}</strong><small>{{ $topup->public_id }} · Rp{{ number_format($topup->amount,0,',','.') }}</small></div><a class="link" href="{{ route('admin.topups.show',$topup) }}">Review</a></div>@empty<div class="empty">Tidak ada pembayaran yang menunggu review.</div>@endforelse
</section>
<section class="card"><div class="card-head"><h2>Akses cepat</h2></div><div class="quick">
<a href="{{ route('admin.orders.index',['status'=>'queued']) }}"><strong>Antrean server</strong><small>{{ $queuedOrders }} pesanan perlu Allocation manual.</small></a>
<a href="{{ route('admin.products.index') }}"><strong>Kelola produk</strong><small>Atur harga, Egg, resource, dan Node.</small></a>
<a href="{{ route('admin.users.index') }}"><strong>Pelanggan</strong><small>Lihat akun dan saldo wallet.</small></a>
<a href="{{ route('admin.pterodactyl.settings') }}"><strong>Integrasi API</strong><small>Sinkronkan Egg, Node, dan Allocation.</small></a>
</div></section>
</div></section>
<div class="foot">ZY4 ADMIN CONSOLE · AKSES TERBATAS UNTUK ADMINISTRATOR</div>
</main></body></html>
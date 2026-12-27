<style>
:root{--zy4-bg:#080d18;--zy4-panel:#0e1726;--zy4-border:#223247;--zy4-muted:#93a4b8;--zy4-accent:#54d6e8;--zy4-text:#eef5ff}
body{padding-left:258px!important;min-height:100vh;background:radial-gradient(ellipse at 78% -12%,rgba(14,116,144,.20),transparent 43%),var(--zy4-bg)!important;color:var(--zy4-text)!important}
.zy4-customer-sidebar{position:fixed;inset:0 auto 0 0;width:258px;padding:25px 16px;background:rgba(9,16,29,.97);border-right:1px solid var(--zy4-border);display:flex;flex-direction:column;z-index:50;backdrop-filter:blur(18px)}
.zy4-customer-brand{display:flex;align-items:center;gap:11px;padding:4px 9px 25px;border-bottom:1px solid var(--zy4-border);color:var(--zy4-text);text-decoration:none}
.zy4-customer-logo{width:40px;height:40px;display:grid;place-items:center;border-radius:13px;background:linear-gradient(135deg,#0891b2,#4f46e5);font-weight:900;color:white;letter-spacing:-.08em}
.zy4-customer-brand strong{display:block;font-size:15px;letter-spacing:.12em}.zy4-customer-brand small{display:block;color:var(--zy4-muted);font-size:10px;letter-spacing:.15em;margin-top:3px}
.zy4-customer-section{margin:24px 10px 9px;color:#70839a;font-size:10px;font-weight:800;letter-spacing:.16em}
.zy4-customer-nav{display:grid;gap:5px}.zy4-customer-nav a{display:flex;align-items:center;gap:12px;padding:11px 12px;border:1px solid transparent;border-radius:10px;color:#a9b9cc;text-decoration:none;font-size:13px;font-weight:600;transition:.18s}
.zy4-customer-nav a:hover{background:#121f31;color:white}.zy4-customer-nav a.active{background:linear-gradient(90deg,rgba(8,145,178,.19),rgba(79,70,229,.10));border-color:rgba(84,214,232,.22);color:#8beafa}
.zy4-customer-nav .ico{width:20px;text-align:center;font-size:15px}
.zy4-customer-profile{margin-top:auto;padding:14px 10px 0;border-top:1px solid var(--zy4-border);display:flex;gap:10px;align-items:center}.zy4-customer-avatar{width:36px;height:36px;display:grid;place-items:center;border-radius:50%;background:#17364a;color:#8beafa;font-weight:800}.zy4-customer-profile strong{display:block;font-size:12px;max-width:145px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.zy4-customer-profile small{color:var(--zy4-muted);font-size:10px}
.zy4-customer-logout{margin:12px 0 0;width:100%;padding:10px 12px;border:1px solid var(--zy4-border);border-radius:9px;background:#101d2d;color:#c4d3e3;text-align:left}
body>.top{position:sticky;top:0;z-index:20;min-height:68px;padding:18px clamp(20px,4vw,48px)!important;background:rgba(10,18,31,.88)!important;border-bottom:1px solid var(--zy4-border)!important;backdrop-filter:blur(14px)}
body>.wrap{max-width:1440px!important;margin:0 auto!important;padding:36px clamp(18px,4vw,48px)!important}
@media(max-width:850px){body{padding-left:0!important;padding-bottom:72px}.zy4-customer-sidebar{inset:auto 0 0;width:100%;height:68px;padding:7px 8px;border-right:0;border-top:1px solid var(--zy4-border);flex-direction:row;overflow-x:auto}.zy4-customer-brand,.zy4-customer-section,.zy4-customer-profile{display:none}.zy4-customer-nav{display:flex;gap:5px;min-width:max-content;margin:auto}.zy4-customer-nav a{flex-direction:column;gap:3px;min-width:65px;padding:7px 9px;font-size:9px}.zy4-customer-nav .ico{font-size:17px}.zy4-customer-nav a span:last-child{white-space:nowrap}body>.top{padding:14px 18px!important}body>.wrap{padding:24px 16px!important}}
</style>
<aside class="zy4-customer-sidebar" aria-label="Navigasi pelanggan">
<a class="zy4-customer-brand" href="{{ route('panel.dashboard') }}"><span class="zy4-customer-logo">ZY4</span><span><strong>ZY4 HOSTING</strong><small>CLIENT AREA</small></span></a>
<div class="zy4-customer-section">WORKSPACE</div>
<nav class="zy4-customer-nav">
<a class="{{ request()->routeIs('panel.dashboard') ? 'active' : '' }}" href="{{ route('panel.dashboard') }}"><span class="ico">⌂</span><span>Dashboard</span></a>
<a class="{{ request()->routeIs('servers.*') ? 'active' : '' }}" href="{{ route('servers.index') }}"><span class="ico">▣</span><span>Server saya</span></a>
<a class="{{ request()->routeIs('orders.*') ? 'active' : '' }}" href="{{ route('orders.index') }}"><span class="ico">▤</span><span>Pesanan</span></a>
<a class="{{ request()->routeIs('topups.*') ? 'active' : '' }}" href="{{ route('topups.index') }}"><span class="ico">＄</span><span>Wallet</span></a>
<a class="{{ request()->routeIs('notifications.*') ? 'active' : '' }}" href="{{ route('notifications.index') }}"><span class="ico">◉</span><span>Notifikasi</span></a>
</nav>
<div class="zy4-customer-section">ACCOUNT</div>
<nav class="zy4-customer-nav">
<a class="{{ request()->routeIs('profile.*') ? 'active' : '' }}" href="{{ route('profile.show') }}"><span class="ico">♙</span><span>Profil akun</span></a>
<a class="{{ request()->routeIs('client-api-key.*') ? 'active' : '' }}" href="{{ route('client-api-key.show') }}"><span class="ico">⌘</span><span>Pterodactyl API</span></a>
<a href="{{ route('products.index') }}"><span class="ico">◈</span><span>Katalog hosting</span></a>
</nav>
<div class="zy4-customer-profile"><span class="zy4-customer-avatar">{{ strtoupper(substr(auth()->user()->name,0,1)) }}</span><span><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->email }}</small></span></div>
<form method="post" action="{{ route('panel.logout') }}">@csrf<button class="zy4-customer-logout" type="submit">Keluar dari akun</button></form>
</aside>
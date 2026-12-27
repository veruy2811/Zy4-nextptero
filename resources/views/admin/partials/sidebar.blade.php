<style>
:root{--zy4-bg:#080d18;--zy4-panel:#0e1726;--zy4-border:#223247;--zy4-muted:#93a4b8;--zy4-accent:#54d6e8;--zy4-text:#eef5ff}
body{padding-left:264px!important;min-height:100vh;background:radial-gradient(ellipse at 75% -10%,rgba(14,116,144,.18),transparent 42%),var(--zy4-bg)!important;color:var(--zy4-text)!important}
.zy4-admin-sidebar{position:fixed;inset:0 auto 0 0;width:264px;padding:25px 16px;background:rgba(9,16,29,.97);border-right:1px solid var(--zy4-border);display:flex;flex-direction:column;z-index:50;backdrop-filter:blur(18px)}
.zy4-admin-brand{display:flex;align-items:center;gap:11px;padding:4px 9px 25px;border-bottom:1px solid var(--zy4-border);color:var(--zy4-text);text-decoration:none}
.zy4-admin-logo{width:38px;height:38px;display:grid;place-items:center;border-radius:12px;background:linear-gradient(135deg,#0891b2,#4f46e5);font-weight:900;color:white;letter-spacing:-.08em}
.zy4-admin-brand strong{display:block;font-size:15px;letter-spacing:.12em}.zy4-admin-brand small{display:block;color:var(--zy4-muted);font-size:10px;letter-spacing:.16em;margin-top:3px}
.zy4-admin-label{margin:24px 10px 9px;color:#70839a;font-size:10px;font-weight:800;letter-spacing:.16em}
.zy4-admin-nav{display:grid;gap:5px}.zy4-admin-nav a{display:flex;align-items:center;gap:12px;padding:11px 12px;border:1px solid transparent;border-radius:10px;color:#a9b9cc;text-decoration:none;font-size:13px;font-weight:600;transition:.18s}
.zy4-admin-nav a:hover{background:#121f31;color:white}.zy4-admin-nav a.active{background:linear-gradient(90deg,rgba(8,145,178,.19),rgba(79,70,229,.10));border-color:rgba(84,214,232,.22);color:#8beafa}
.zy4-admin-nav .ico{width:20px;text-align:center;font-size:15px}
.zy4-admin-bottom{margin-top:auto;padding-top:16px;border-top:1px solid var(--zy4-border)}
.zy4-admin-bottom a{display:block;padding:10px 12px;color:#a9b9cc;text-decoration:none;font-size:13px}
.zy4-admin-bottom form{padding:0 10px}.zy4-admin-bottom button{width:100%;text-align:left;background:#251522!important;border-color:#603044!important;color:#ffb4c4!important}
body>.top{position:sticky;top:0;z-index:20;min-height:68px;padding:18px clamp(20px,4vw,48px)!important;background:rgba(10,18,31,.88)!important;border-bottom:1px solid var(--zy4-border)!important;backdrop-filter:blur(14px)}
body>.wrap{max-width:1440px!important;margin:0 auto!important;padding:36px clamp(18px,4vw,48px)!important}
@media(max-width:850px){body{padding-left:0!important;padding-bottom:72px}.zy4-admin-sidebar{inset:auto 0 0;width:100%;height:68px;padding:7px 8px;border-right:0;border-top:1px solid var(--zy4-border);flex-direction:row;overflow-x:auto}.zy4-admin-brand,.zy4-admin-label,.zy4-admin-bottom{display:none}.zy4-admin-nav{display:flex;gap:5px;min-width:max-content;margin:auto}.zy4-admin-nav a{flex-direction:column;gap:3px;min-width:65px;padding:7px 9px;font-size:9px}.zy4-admin-nav .ico{font-size:17px}.zy4-admin-nav a.active{border-color:transparent}.zy4-admin-nav a span:last-child{white-space:nowrap}body>.top{padding:14px 18px!important}body>.wrap{padding:24px 16px!important}}
</style>
<aside class="zy4-admin-sidebar" aria-label="Navigasi admin">
<a class="zy4-admin-brand" href="{{ route('admin.dashboard') }}"><span class="zy4-admin-logo">ZY4</span><span><strong>ZY4 CONTROL</strong><small>ADMIN CONSOLE</small></span></a>
<div class="zy4-admin-label">WORKSPACE</div>
<nav class="zy4-admin-nav">
<a class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}"><span class="ico">⌂</span><span>Overview</span></a>
<a class="{{ request()->routeIs('admin.orders.*') ? 'active' : '' }}" href="{{ route('admin.orders.index') }}"><span class="ico">▤</span><span>Pesanan</span></a>
<a class="{{ request()->routeIs('admin.products.*') ? 'active' : '' }}" href="{{ route('admin.products.index') }}"><span class="ico">◈</span><span>Produk</span></a>
<a class="{{ request()->routeIs('admin.users.*') ? 'active' : '' }}" href="{{ route('admin.users.index') }}"><span class="ico">♙</span><span>Pelanggan</span></a>
<a class="{{ request()->routeIs('admin.topups.*') ? 'active' : '' }}" href="{{ route('admin.topups.index') }}"><span class="ico">＄</span><span>Pembayaran</span></a>
</nav>
<div class="zy4-admin-label">SYSTEM</div>
<nav class="zy4-admin-nav">
<a class="{{ request()->routeIs('admin.pterodactyl.*') ? 'active' : '' }}" href="{{ route('admin.pterodactyl.settings') }}"><span class="ico">⌘</span><span>Pterodactyl</span></a>
<a class="{{ request()->routeIs('admin.settings.*') ? 'active' : '' }}" href="{{ route('admin.settings.general.edit') }}"><span class="ico">⚙</span><span>Pengaturan</span></a>
</nav>
<div class="zy4-admin-bottom"><a href="{{ route('panel.dashboard') }}">← Area pelanggan</a><form method="post" action="{{ route('panel.logout') }}">@csrf<button type="submit">Keluar dari akun</button></form></div>
</aside>
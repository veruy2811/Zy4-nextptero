<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'ZY4 Hosting') }}</title>
    <meta name="description" content="Cloud hosting yang simpel, cepat, dan andal.">
    <style>
        :root{color-scheme:dark;font-family:Inter,ui-sans-serif,system-ui,sans-serif;background:#070b14;color:#eef4ff}
        *{box-sizing:border-box}body{margin:0;min-height:100vh;background:radial-gradient(ellipse at 70% 10%,#123c4c 0,transparent 42%),#070b14}
        header{max-width:1120px;margin:auto;padding:28px 24px;display:flex;justify-content:space-between;align-items:center}
        .brand{font-weight:800;letter-spacing:.08em;color:#67e8f9}.nav{color:#b8c6d9;text-decoration:none}
        main{max-width:1120px;margin:9vh auto 0;padding:24px}.eyebrow{color:#67e8f9;text-transform:uppercase;letter-spacing:.18em;font-size:.78rem}
        h1{font-size:clamp(2.8rem,8vw,5.8rem);line-height:1.02;max-width:850px;margin:18px 0}
        p{color:#a9b8cb;font-size:1.12rem;max-width:620px;line-height:1.8}.cta{display:inline-block;margin-top:20px;padding:14px 22px;border-radius:12px;background:#06b6d4;color:#04131b;text-decoration:none;font-weight:800}
        footer{max-width:1120px;margin:12vh auto 0;padding:24px;color:#6b7b91}
    </style>
</head>
<body>
<header><div class="brand">ZY4 HOSTING</div><a class="nav" href="{{ rtrim(config('app.url'), '/') }}">Beranda</a></header>
<main><div class="eyebrow">Cloud infrastructure, made simple</div><h1>Hosting yang siap mengikuti ambisi lu.</h1><p>Kelola project, game server, dan workload lu dari satu tempat. Pilih layanan yang sesuai dan mulai dalam beberapa langkah.</p><a class="cta" href="https://{{ env('PANEL_DOMAIN') }}">Buka Panel</a></main>
<footer>© {{ date('Y') }} {{ config('app.name', 'ZY4 Hosting') }}. All rights reserved.</footer>
</body>
</html>

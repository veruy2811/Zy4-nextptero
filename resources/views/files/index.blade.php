<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>File manager — {{ $order->server_name }}</title><style>
:root{color-scheme:dark;font-family:Inter,system-ui,sans-serif;background:#080d17;color:#edf4ff}body{margin:0}.top{padding:18px 5%;background:#0b1420;border-bottom:1px solid #203447}.wrap{max-width:1100px;margin:30px auto;padding:0 18px}.card{background:#0d1725;border:1px solid #203447;border-radius:14px;padding:18px;margin:14px 0}.muted{color:#9aadc2}a{color:#67e8f9;text-decoration:none}input{background:#101f30;color:#edf4ff;border:1px solid #36536b;border-radius:8px;padding:9px}.btn{background:#0e7490;color:white;border:0;border-radius:8px;padding:9px 13px;cursor:pointer}table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:11px;border-bottom:1px solid #203447}form.inline{display:inline}
</style></head><body><header class="top"><a href="{{ route('orders.show',$order) }}">← {{ $order->server_name }}</a> · FILE MANAGER</header><main class="wrap"><h1>File manager</h1>@if(session('status'))<p>{{ session('status') }}</p>@endif<p class="muted">Direktori saat ini: <code>{{ $directory }}</code></p><section class="card"><form method="post" action="{{ route('servers.files.folder',$order) }}">@csrf<input type="hidden" name="directory" value="{{ $directory }}"><input name="name" placeholder="Nama folder" required><button class="btn" type="submit">Buat folder</button></form></section><section class="card"><table><thead><tr><th>Nama</th><th>Tipe</th><th>Ukuran</th><th>Aksi</th></tr></thead><tbody>
@if($directory!=='/')<tr><td colspan="4"><a href="{{ route('servers.files',$order) }}?directory={{ urlencode(dirname($directory)==='.'?'/':dirname($directory)) }}">↰ ..</a></td></tr>@endif
@forelse($entries as $entry)
@php($attr=$entry['attributes']??[])
@php($name=$attr['name']??'')
@php($isDir=!($attr['is_file']??false))
@php($fullPath=rtrim($directory,'/').'/'.$name)
<tr><td>@if($isDir)<a href="{{ route('servers.files',$order) }}?directory={{ urlencode($fullPath) }}">📁 {{ $name }}</a>@else{{ $name }}@endif</td><td>{{ $isDir?'Folder':'File' }}</td><td>{{ number_format(($attr['size']??0)/1024,1) }} KB</td><td>
@if(!$isDir && ($attr['is_editable']??false))<a href="{{ route('servers.files.edit',$order) }}?file={{ urlencode($fullPath) }}">Edit</a> · @endif
@if(!$isDir)<a href="{{ route('servers.files.download',$order) }}?file={{ urlencode($fullPath) }}">Download</a> · @endif
<form class="inline" method="post" action="{{ route('servers.files.delete',$order) }}" onsubmit="return confirm('Hapus file/folder ini?')">@csrf<input type="hidden" name="directory" value="{{ $directory }}"><input type="hidden" name="file" value="{{ $name }}"><button class="btn" type="submit">Hapus</button></form>
</td></tr>
@empty<tr><td colspan="4" class="muted">Direktori kosong.</td></tr>@endforelse
</tbody></table></section></main></body></html>

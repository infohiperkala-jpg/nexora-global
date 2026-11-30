<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Media Library — NEXORA GLOBAL</title>
<style>
body{font-family:system-ui,sans-serif;background:#f4f6f9;color:#182230;margin:0}header{background:#152238;color:white;padding:18px 5%}main{max-width:1200px;margin:26px auto;padding:0 16px}
.panel,.asset{background:white;border:1px solid #e2e8f0;border-radius:10px;padding:16px;margin:14px 0}.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:14px}
label{display:block;font-weight:600;margin:9px 0 5px}input,select{box-sizing:border-box;width:100%;padding:9px;border:1px solid #cbd5e1;border-radius:6px}button{padding:9px 13px;border:0;border-radius:6px;background:#1d5eaa;color:white;cursor:pointer;margin-top:10px}.danger{background:#a52a2a}.asset img{width:100%;height:160px;object-fit:contain;background:#eef2f6;border-radius:7px}.muted{color:#667085;font-size:13px}.status{background:#e8f5ed;padding:12px;border-radius:8px}.asset form{margin-top:8px}
</style></head><body><header><strong>NEXORA GLOBAL / Media Library</strong> · <a style="color:white" href="{{ route('admin.dashboard') }}">Dashboard</a></header><main>
<h1>Media library</h1><p class="muted">Images are stored under public/uploads/media using random filenames. SVG and executable files are not accepted.</p>
@if(session('status'))<p class="status">{{ session('status') }}</p>@endif
@if($errors->any())<section class="panel"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></section>@endif
<section class="panel"><h2>Upload images</h2><form method="post" enctype="multipart/form-data" action="{{ route('admin.media.store') }}">@csrf
<label>Choose up to 12 images (JPG, PNG, WebP or GIF; max 5 MB each)</label><input type="file" name="files[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple required>
<label>Collection</label><input name="collection" value="general" maxlength="60" pattern="[A-Za-z0-9_-]+" required>
<label>Default alternative text</label><input name="alt_text" maxlength="190"><button>Upload selected images</button></form></section>
<form method="get" class="panel"><div class="grid"><div><label>Search filename / alt text</label><input name="search" value="{{ request('search') }}"></div><div><label>Collection</label><select name="collection"><option value="">All collections</option>@foreach($collections as $collection)<option value="{{ $collection }}" @selected(request('collection')===$collection)>{{ $collection }}</option>@endforeach</select></div></div><button>Filter media</button></form>
<p class="muted">{{ $assets->total() }} asset(s)</p>
<div class="grid">@forelse($assets as $asset)<article class="asset">
<a href="{{ asset($asset->path) }}" target="_blank" rel="noopener"><img src="{{ asset($asset->path) }}" alt="{{ $asset->alt_text ?? '' }}" loading="lazy"></a>
<strong>{{ $asset->original_name }}</strong><p class="muted">{{ $asset->mime_type }} · {{ number_format($asset->size_bytes/1024,1) }} KB · {{ $asset->width ?? '?' }}×{{ $asset->height ?? '?' }}</p>
<p class="muted">Path: <code>{{ $asset->path }}</code></p>
<button type="button" onclick="navigator.clipboard.writeText('{{ asset($asset->path) }}')">Copy public URL</button>
<form method="post" action="{{ route('admin.media.update',$asset) }}">@csrf @method('put')
<label>Alt text</label><input name="alt_text" value="{{ $asset->alt_text }}" maxlength="190">
<label>Collection</label><input name="collection" value="{{ $asset->collection }}" maxlength="60" pattern="[A-Za-z0-9_-]+" required><button>Save details</button></form>
<form method="post" action="{{ route('admin.media.destroy',$asset) }}" onsubmit="return confirm('Delete this media file permanently?')">@csrf @method('delete')<button class="danger">Delete file</button></form>
</article>@empty<p class="muted">No media assets uploaded yet.</p>@endforelse</div>
{{ $assets->links() }}
</main></body></html>

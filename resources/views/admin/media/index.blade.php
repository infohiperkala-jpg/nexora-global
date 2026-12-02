<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(), 0, 2), ['fa','ar','he','ur'], true) ? 'rtl' : 'ltr' }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>کتابخانه رسانه — NEXORA GLOBAL</title>
<style>
body{font-family:system-ui,sans-serif;background:#f4f6f9;color:#182230;margin:0}header{background:#152238;color:white;padding:18px 5%}main{max-width:1200px;margin:26px auto;padding:0 16px}
.panel,.asset{background:white;border:1px solid #e2e8f0;border-radius:10px;padding:16px;margin:14px 0}.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:14px}
label{display:block;font-weight:600;margin:9px 0 5px}input,select{box-sizing:border-box;width:100%;padding:9px;border:1px solid #cbd5e1;border-radius:6px}button{padding:9px 13px;border:0;border-radius:6px;background:#1d5eaa;color:white;cursor:pointer;margin-top:10px}.danger{background:#a52a2a}.asset img{width:100%;height:160px;object-fit:contain;background:#eef2f6;border-radius:7px}.muted{color:#667085;font-size:13px}.status{background:#e8f5ed;padding:12px;border-radius:8px}.asset form{margin-top:8px}
</style><link rel="stylesheet" href="{{ asset('css/nexora-theme.css') }}"><link rel="stylesheet" href="{{ asset('css/nexora-admin.css') }}"></head><body><header><strong>NEXORA GLOBAL / کتابخانه رسانه</strong> · <a style="color:white" href="{{ route('admin.dashboard') }}">داشبورد</a><button type="button" class="nx-theme-toggle" data-theme-toggle>تغییر پوسته</button></header><main>
<h1>کتابخانه رسانه</h1><p class="muted">تصاویر با نام‌های تصادفی در مسیر public/uploads/media ذخیره می‌شوند. فایل‌های SVG و اجرایی پذیرفته نمی‌شوند.</p>
@if(session('status'))<p class="status">{{ session('status') }}</p>@endif
@if($errors->any())<section class="panel"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></section>@endif
<section class="panel"><h2>بارگذاری تصاویر</h2><form method="post" enctype="multipart/form-data" action="{{ route('admin.media.store') }}">@csrf
<label>حداکثر ۱۲ تصویر انتخاب کنید (JPG، PNG، WebP یا GIF؛ حداکثر ۵ مگابایت برای هر فایل)</label><input type="file" name="files[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple required>
<label>مجموعه</label><input name="collection" value="general" maxlength="60" pattern="[A-Za-z0-9_-]+" required>
<label>متن جایگزین پیش‌فرض</label><input name="alt_text" maxlength="190"><button>بارگذاری تصاویر انتخاب‌شده</button></form></section>
<form method="get" class="panel"><div class="grid"><div><label>جستجوی نام فایل / متن جایگزین</label><input name="search" value="{{ request('search') }}"></div><div><label>مجموعه</label><select name="collection"><option value="">همه مجموعه‌ها</option>@foreach($collections as $collection)<option value="{{ $collection }}" @selected(request('collection')===$collection)>{{ $collection }}</option>@endforeach</select></div></div><button>فیلتر رسانه</button></form>
<p class="muted">{{ $assets->total() }} رسانه</p>
<div class="grid">@forelse($assets as $asset)<article class="asset">
<a href="{{ asset($asset->path) }}" target="_blank" rel="noopener"><img src="{{ asset($asset->path) }}" alt="{{ $asset->alt_text ?? '' }}" loading="lazy"></a>
<strong>{{ $asset->original_name }}</strong><p class="muted">{{ $asset->mime_type }} · {{ number_format($asset->size_bytes/1024,1) }} KB · {{ $asset->width ?? '?' }}×{{ $asset->height ?? '?' }}</p>
<p class="muted">مسیر: <code>{{ $asset->path }}</code></p>
<button type="button" onclick="navigator.clipboard.writeText('{{ asset($asset->path) }}')">کپی نشانی عمومی</button>
<form method="post" action="{{ route('admin.media.update',$asset) }}">@csrf @method('put')
<label>متن جایگزین</label><input name="alt_text" value="{{ $asset->alt_text }}" maxlength="190">
<label>مجموعه</label><input name="collection" value="{{ $asset->collection }}" maxlength="60" pattern="[A-Za-z0-9_-]+" required><button>ذخیره جزئیات</button></form>
<form method="post" action="{{ route('admin.media.destroy',$asset) }}" onsubmit="return confirm('این فایل رسانه‌ای برای همیشه حذف شود؟')">@csrf @method('delete')<button class="danger">حذف فایل</button></form>
</article>@empty<p class="muted">هنوز رسانه‌ای بارگذاری نشده است.</p>@endforelse</div>
{{ $assets->links() }}
</main><script src="{{ asset('js/nexora-theme.js') }}" defer></script></body></html>

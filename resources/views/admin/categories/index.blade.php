<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(), 0, 2), ['fa','ar','he','ur'], true) ? 'rtl' : 'ltr' }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>دسته‌بندی‌ها — NEXORA GLOBAL</title>
<style>body{font-family:system-ui,sans-serif;background:#f4f6f9;color:#182230;margin:0}header{background:#152238;color:white;padding:18px 5%}header a{color:white}main{max-width:1100px;margin:28px auto;padding:0 18px}.panel{background:white;border:1px solid #e3e8ef;border-radius:10px;padding:18px;margin:14px 0}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px}input,select,textarea{width:100%;box-sizing:border-box;padding:9px;border:1px solid #cbd5e1;border-radius:6px}label{display:block;font-weight:600;margin:8px 0 5px}.btn{padding:9px 13px;border:0;border-radius:6px;background:#1d5eaa;color:white;cursor:pointer}.row{display:grid;grid-template-columns:1.2fr 1fr 1fr .6fr .5fr auto;gap:8px;align-items:end;border-top:1px solid #e8edf2;padding:12px 0}.muted{color:#667085}.status{background:#e8f5ed;padding:10px;border-radius:8px}@media(max-width:750px){.row{grid-template-columns:1fr 1fr}.row button{grid-column:span 2}}</style></head>
<body><header><strong>NEXORA GLOBAL / مدیریت</strong> · <a href="{{ route('admin.dashboard') }}">داشبورد</a></header><main>
<h1>مدیریت پویای دسته‌بندی‌ها</h1><p class="muted">دسته‌بندی‌ها در پایگاه داده ذخیره می‌شوند؛ می‌توانید بدون تغییر کد برنامه، آن‌ها را ایجاد، تو‌در‌تو، مرتب یا غیرفعال کنید.</p>
@if(session('status'))<p class="status">{{ session('status') }}</p>@endif
<section class="panel"><h2>ایجاد دسته‌بندی</h2><form method="post" action="{{ route('admin.categories.store') }}">@csrf
<div class="grid"><div><label>نام</label><input name="name" maxlength="160" required></div><div><label>دسته‌بندی والد</label><select name="parent_id"><option value="">سطح اصلی</option>@foreach($parents as $parent)<option value="{{ $parent->id }}">{{ $parent->name }}</option>@endforeach</select></div><div><label>وضعیت</label><select name="status"><option value="active">فعال</option><option value="inactive">غیرفعال</option></select></div><div><label>ترتیب نمایش</label><input type="number" min="0" name="sort_order" value="0" required></div></div><label>توضیحات</label><textarea name="description" rows="2"></textarea><p><button class="btn">ایجاد دسته‌بندی</button></p></form></section>
<section class="panel"><h2>دسته‌بندی‌های موجود</h2>
@foreach($categories as $category)
<form class="row" method="post" action="{{ route('admin.categories.update',$category) }}">@csrf @method('PUT')
<div><label>نام</label><input name="name" value="{{ $category->name }}" required maxlength="160"><a href="{{ route('admin.categories.attributes.index',$category) }}">فیلدهای پویا</a></div>
<div><label>والد</label><select name="parent_id"><option value="">سطح اصلی</option>@foreach($parents as $parent)@if($parent->id !== $category->id)<option value="{{ $parent->id }}" @selected($category->parent_id===$parent->id)>{{ $parent->name }}</option>@endif @endforeach</select></div>
<div><label>توضیحات</label><input name="description" value="{{ $category->description }}"></div>
<div><label>وضعیت</label><select name="status"><option value="active" @selected($category->status==='active')>فعال</option><option value="inactive" @selected($category->status==='inactive')>غیرفعال</option></select></div>
<div><label>ترتیب</label><input type="number" min="0" name="sort_order" value="{{ $category->sort_order }}"></div>
<div><button class="btn">ذخیره</button></div>
</form>
<form method="post" action="{{ route('admin.categories.destroy',$category) }}" onsubmit="return confirm('این دسته‌بندی حذف شود؟')">@csrf @method('DELETE')<button style="border:0;background:none;color:#a22;cursor:pointer">حذف {{ $category->name }}</button></form>
@endforeach
{{ $categories->links() }}</section></main></body></html>

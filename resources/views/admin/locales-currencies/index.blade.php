<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(), 0, 2), ['fa','ar','he','ur'], true) ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>زبان‌ها و ارزها — NEXORA GLOBAL</title>
<style>
body{font-family:system-ui,sans-serif;background:#f4f6f9;color:#182230;margin:0}header{background:#152238;color:white;padding:18px 5%}main{max-width:1150px;margin:26px auto;padding:0 16px}
section,article{background:white;border:1px solid #e3e8ef;border-radius:10px;padding:18px;margin:16px 0}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px}label{display:block;font-weight:600;margin:9px 0 5px}
input{box-sizing:border-box;width:100%;padding:9px;border:1px solid #cbd5e1;border-radius:6px}button{padding:9px 14px;border:0;border-radius:6px;background:#1d5eaa;color:white;cursor:pointer;margin-top:12px}
.muted{color:#667085;font-size:13px}.status{background:#e8f5ed;padding:12px;border-radius:8px}.pill{font-size:12px;background:#edf2f7;padding:3px 7px;border-radius:10px}
</style><link rel="stylesheet" href="{{ asset('css/nexora-theme.css') }}"><link rel="stylesheet" href="{{ asset('css/nexora-admin.css') }}"></head>
<body><header><strong>NEXORA GLOBAL / زبان‌ها و ارزها</strong> · <a style="color:white" href="{{ route('admin.dashboard') }}">داشبورد</a><button type="button" class="nx-theme-toggle" data-theme-toggle>تغییر پوسته</button></header>
<main><h1>زبان‌ها و ارزها</h1>
<p class="muted">زبان‌ها و ارزهای قابل استفاده را مدیریت کنید. افزودن زبان، محتوای موجود را خودکار ترجمه نمی‌کند. نرخ‌های ارزی واردشده در این بخش صرفاً نرخ مرجع دستی هستند.</p>
@if(session('status'))<p class="status">{{ session('status') }}</p>@endif
@if($errors->any())<section role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></section>@endif
<section><h2>افزودن زبان</h2><form method="post" action="{{ route('admin.locales.store') }}">@csrf
<div class="grid"><div><label>کد زبان</label><input name="code" required maxlength="12" placeholder="fa or en-GB"></div><div><label>نام بومی</label><input name="native_name" required maxlength="100" placeholder="فارسی"></div><div><label>نام انگلیسی</label><input name="english_name" required maxlength="100" placeholder="Persian"></div><div><label>ترتیب نمایش</label><input name="sort_order" type="number" min="0" value="0" required></div></div><button>افزودن زبان</button></form></section>
<h2>زبان‌های موجود</h2>
@forelse($locales as $locale)<article><strong>{{ $locale->native_name }}</strong> <span class="pill">{{ $locale->code }}</span> <span class="muted">{{ $locale->english_name }}</span> @if($locale->is_default)<span class="pill">پیش‌فرض</span>@endif
<form method="post" action="{{ route('admin.locales.update',$locale) }}">@csrf @method('put')
<div class="grid"><div><label>نام بومی</label><input name="native_name" value="{{ $locale->native_name }}" required></div><div><label>نام انگلیسی</label><input name="english_name" value="{{ $locale->english_name }}" required></div><div><label>ترتیب نمایش</label><input type="number" name="sort_order" min="0" value="{{ $locale->sort_order }}"></div></div>
<label><input style="width:auto" type="checkbox" name="is_active" value="1" @checked($locale->is_active)> فعال</label><label><input style="width:auto" type="checkbox" name="is_default" value="1" @checked($locale->is_default)> زبان پیش‌فرض</label><button>ذخیره زبان</button></form></article>
@empty<p class="muted">هنوز زبانی پیکربندی نشده است.</p>@endforelse
<section><h2>افزودن ارز</h2><form method="post" action="{{ route('admin.currencies.store') }}">@csrf
<div class="grid"><div><label>کد ISO</label><input name="code" required maxlength="3" pattern="[A-Z]{3}" placeholder="EUR"></div><div><label>نام</label><input name="name" required maxlength="100" placeholder="Euro"></div><div><label>نماد</label><input name="symbol" maxlength="12" placeholder="€"></div><div><label>تعداد رقم اعشار</label><input name="decimal_places" type="number" min="0" max="6" value="2"></div><div><label>نرخ دستی به ارز پایه</label><input name="manual_rate_to_base" type="number" min="0.000000000001" step="any" placeholder="در صورت نامشخص‌بودن خالی بگذارید"></div></div><button>افزودن ارز</button></form></section>
<h2>ارزهای موجود</h2>
@forelse($currencies as $currency)<article><strong>{{ $currency->code }}</strong> — {{ $currency->name }} <span class="pill">{{ $currency->symbol }}</span> @if($currency->is_default)<span class="pill">پیش‌فرض</span>@endif
<p class="muted">نرخ دستی به ارز پایه: {{ $currency->manual_rate_to_base ?? 'تنظیم نشده' }} · آخرین به‌روزرسانی: {{ $currency->rate_updated_at?->format('Y-m-d H:i') ?? '—' }}</p>
<form method="post" action="{{ route('admin.currencies.update',$currency) }}">@csrf @method('put')
<div class="grid"><div><label>نام</label><input name="name" value="{{ $currency->name }}" required></div><div><label>نماد</label><input name="symbol" value="{{ $currency->symbol }}"></div><div><label>تعداد رقم اعشار</label><input name="decimal_places" type="number" min="0" max="6" value="{{ $currency->decimal_places }}"></div><div><label>نرخ دستی به ارز پایه</label><input name="manual_rate_to_base" type="number" min="0.000000000001" step="any" value="{{ $currency->manual_rate_to_base }}"></div></div>
<label><input style="width:auto" type="checkbox" name="is_active" value="1" @checked($currency->is_active)> فعال</label><label><input style="width:auto" type="checkbox" name="is_default" value="1" @checked($currency->is_default)> ارز پیش‌فرض</label><button>ذخیره ارز</button></form></article>
@empty<p class="muted">هنوز ارزی پیکربندی نشده است.</p>@endforelse
</main><script src="{{ asset('js/nexora-theme.js') }}" defer></script></body></html>

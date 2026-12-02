<!doctype html>
<html lang="{{ str_replace("_", "-", app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(), 0, 2), ["fa", "ar", "he", "ur"], true) ? "rtl" : "ltr" }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>انبارگردانی دوره‌ای · NEXORA GLOBAL</title><link rel="stylesheet" href="{{ asset('css/vendor/cycle-counts.css') }}"><link rel="stylesheet" href="{{ asset('css/nexora-theme.css') }}"><link rel="stylesheet" href="{{ asset('css/nexora-admin.css') }}"></head>
<body><header><strong>NEXORA GLOBAL / پنل فروشنده</strong><a href="{{ route('vendor.warehouses.index') }}">← انبارها</a><button type="button" class="nx-theme-toggle" data-theme-toggle>تغییر پوسته</button></header><main>
<h1>انبارگردانی دوره‌ای</h1><p class="muted">موجودی فیزیکی را ثبت کنید، اختلاف‌ها را بررسی کنید و سپس تعدیل کنترل‌شده را برای موجودی انبار و موجودی کلی محصول/تنوع اعمال کنید.</p>
@if(session('status'))<p class="notice">{{ session('status') }}</p>@endif
@if($errors->any())<div class="error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="panel"><h2>شروع انبارگردانی</h2><form method="post" action="{{ route('vendor.warehouses.cycle-counts.store') }}">@csrf<div class="grid">
<label>انبار<select name="warehouse_id" required>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}">{{ $warehouse->name }} ({{ $warehouse->code }})</option>@endforeach</select></label>
<label>شناسه<input name="reference" maxlength="50" required placeholder="CC-2026-001"></label><label>یادداشت<input name="note" maxlength="2000"></label></div><button @if($warehouses->isEmpty()) disabled @endif>ایجاد پیش‌نویس انبارگردانی</button></form></section>
<section class="panel"><h2>سوابق انبارگردانی</h2>
@forelse($counts as $count)<article class="count"><div class="count-head"><div><strong>{{ $count->reference }}</strong><small>{{ $count->warehouse->name }} · {{ $count->created_at }}</small></div><span class="status">{{ ['draft'=>'پیش‌نویس','completed'=>'تکمیل‌شده','posted'=>'ثبت‌شده','cancelled'=>'لغوشده'][$count->status] ?? $count->status }}</span></div>
@if($count->status === 'draft')
<form method="post" action="{{ route('vendor.warehouses.cycle-counts.lines.store',$count) }}">@csrf<div class="grid">
<label>محصول<select name="product_id" required>@foreach($products as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach</select></label>
<label>شناسه تنوع (در صورت وجود)<input type="number" min="1" name="product_variant_id"></label><label>تعداد شمارش‌شده فیزیکی<input type="number" min="0" name="counted_quantity" required></label></div><button @if($products->isEmpty()) disabled @endif>ذخیره physical count</button></form>
@endif
<div class="table-wrap"><table><thead><tr><th>محصول</th><th>موجودی مورد انتظار</th><th>موجودی شمارش‌شده</th><th>میزان اختلاف</th></tr></thead><tbody>
@forelse($count->lines as $line)<tr><td>{{ $line->product->name }} @if($line->variant) / {{ $line->variant->name }} @endif</td><td>{{ $line->expected_quantity }}</td><td>{{ $line->counted_quantity }}</td><td class="{{ $line->variance < 0 ? 'negative' : ($line->variance > 0 ? 'positive' : '') }}">{{ $line->variance > 0 ? '+' : '' }}{{ $line->variance }}</td></tr>@empty<tr><td colspan="4">هنوز کالایی شمارش نشده است.</td></tr>@endforelse
</tbody></table></div>
@if($count->status === 'draft')<form method="post" action="{{ route('vendor.warehouses.cycle-counts.complete',$count) }}" onsubmit="return confirm('این انبارگردانی تکمیل و همه اختلاف‌های موجودی ثبت شود؟')">@csrf<button class="complete" @if($count->lines->isEmpty()) disabled @endif>بررسی و تکمیل انبارگردانی</button></form>@endif
</article>@empty<p>هنوز انبارگردانی‌ای ایجاد نشده است.</p>@endforelse
</section></main><script src="{{ asset('js/nexora-theme.js') }}" defer></script></body></html>

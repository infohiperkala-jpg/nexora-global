<!doctype html>
<html lang="{{ str_replace("_", "-", app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(), 0, 2), ["fa", "ar", "he", "ur"], true) ? "rtl" : "ltr" }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>محصولات من — NEXORA GLOBAL</title>
<style>
body{font-family:system-ui,sans-serif;background:#f4f6f9;color:#182230;margin:0}header{background:#152238;color:#fff;padding:18px 5%;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}main{max-width:1100px;margin:28px auto;padding:0 18px}.panel{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:20px;margin:16px 0}.btn{display:inline-block;background:#1d5eaa;color:white;text-decoration:none;padding:10px 14px;border-radius:7px;border:0;cursor:pointer}.muted{color:#667085}table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:12px;border-bottom:1px solid #e8edf2}.status{background:#e8f5ed;padding:12px;border-radius:8px}.pill{padding:4px 8px;background:#eef2f6;border-radius:20px;font-size:12px}@media(max-width:650px){table{font-size:13px}th,td{padding:7px}}
</style><link rel="stylesheet" href="{{ asset('css/nexora-theme.css') }}"><link rel="stylesheet" href="{{ asset('css/nexora-admin.css') }}"></head>
<body>
<header class="vendor-header"><strong>NEXORA GLOBAL / {{ __('مرکز فروشنده') }}</strong><nav class="vendor-nav" aria-label="{{ __('ابزارهای فروشنده') }}"><a href="{{ route('vendor.products.index') }}">{{ __('محصولات') }}</a><a href="{{ route('vendor.fulfillments.index') }}">{{ __('مرسوله‌ها') }}</a><a href="{{ route('vendor.warehouses.index') }}">{{ __('انبارها') }}</a><a href="{{ route('vendor.purchasing.index') }}">{{ __('خرید و تأمین') }}</a><a href="{{ route('vendor.warehouses.cycle-counts.index') }}">{{ __('شمارش موجودی') }}</a><a href="{{ route('vendor.finance.index') }}">{{ __('امور مالی') }}</a></nav><button type="button" class="nx-theme-toggle" data-theme-toggle>{{ __('تغییر پوسته') }}</button></header>
<main>
<h1>مدیریت محصولات</h1><p class="muted">فهرست محصولات، قیمت‌گذاری، موجودی و ارسال محصولات برای بررسی را مدیریت کنید.</p>
@if(session('status'))<p class="status">{{ session('status') }}</p>@endif
<p><a class="btn" href="{{ route('vendor.products.create') }}">+ افزودن محصول</a></p>
<section class="panel">
@if($products->isEmpty())
<p class="muted">هنوز محصولی ثبت نکرده‌اید. نخستین محصول خود را برای بررسی اضافه کنید.</p>
@else
<div style="overflow-x:auto"><table><thead><tr><th>محصول</th><th>SKU</th><th>قیمت‌ها</th><th>موجودی</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
@foreach($products as $product)
<tr>
<td><strong>{{ $product->name }}</strong><br><small class="muted">{{ $product->category?->name ?? 'بدون دسته‌بندی' }}</small></td>
<td>{{ $product->sku ?? '—' }}</td>
<td>@foreach($product->prices as $price)<div>{{ $price->currency_code }} {{ number_format((float)$price->amount,2) }}</div>@endforeach</td>
<td>{{ $product->track_inventory ? $product->stock_quantity : 'بدون رهگیری' }}</td>
<td><span class="pill">{{ ['draft'=>'پیش‌نویس','pending_review'=>'در انتظار بررسی','approved'=>'تأییدشده','rejected'=>'ردشده','published'=>'منتشرشده','inactive'=>'غیرفعال'][$product->status] ?? $product->status }}</span></td>
<td><a href="{{ route('vendor.products.edit',$product) }}">ویرایش</a>
<form method="post" action="{{ route('vendor.products.destroy',$product) }}" style="display:inline" onsubmit="return confirm('آیا این محصول حذف شود؟')">@csrf @method('DELETE')<button type="submit" style="border:0;background:none;color:#a22;cursor:pointer">حذف</button></form></td>
</tr>
@endforeach
</tbody></table></div>
<div>{{ $products->links() }}</div>
@endif
</section>
<form method="post" action="{{ route('logout') }}">@csrf<button class="btn" type="submit">خروج</button></form>
</main><script src="{{ asset('js/nexora-theme.js') }}" defer></script></body></html>

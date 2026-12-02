<!doctype html>
<html lang="{{ str_replace("_", "-", app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(), 0, 2), ["fa", "ar", "he", "ur"], true) ? "rtl" : "ltr" }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ __("بررسی محصولات — NEXORA GLOBAL") }}</title>
<style>body{font-family:system-ui,sans-serif;background:#f4f6f9;color:#182230;margin:0}header{background:#152238;color:white;padding:18px 5%}header a{color:white}main{max-width:1100px;margin:28px auto;padding:0 18px}.panel{background:white;border:1px solid #e3e8ef;border-radius:10px;padding:18px;margin:14px 0}.item{border-bottom:1px solid #e8edf2;padding:16px 0}.muted{color:#667085}.btn{padding:8px 12px;border:0;border-radius:6px;background:#1d5eaa;color:white;cursor:pointer}.danger{background:#a83232}input{padding:8px;border:1px solid #cbd5e1;border-radius:6px;width:min(100%,300px)}.status{padding:12px;background:#e8f5ed;border-radius:8px}</style><link rel="stylesheet" href="{{ asset('css/nexora-theme.css') }}"><link rel="stylesheet" href="{{ asset('css/nexora-admin.css') }}"></head>
<body><header><strong>NEXORA GLOBAL / {{ __("مدیریت") }}</strong> · <a href="{{ route('admin.dashboard') }}">{{ __('داشبورد') }}</a><button type="button" class="nx-theme-toggle" data-theme-toggle>تغییر پوسته</button></header><main>
<h1>{{ __("مدیریت و بررسی محصولات") }}</h1><p class="muted">{{ __("فقط محصولات تأییدشده در فروشگاه عمومی نمایش داده می‌شوند.") }}</p>
@if(session('status'))<p class="status">{{ session('status') }}</p>@endif
<section class="panel">
@forelse($products as $product)
<article class="item"><h2>{{ $product->name }}</h2><p class="muted">{{ __("فروشنده:") }} {{ $product->store->vendorProfile->user->email }} · {{ __("فروشگاه:") }} {{ $product->store->name }} · {{ __("دسته‌بندی:") }} {{ $product->category?->name ?? "—" }}</p>
<p>{{ $product->short_description }}</p>
<p>@foreach($product->prices as $price){{ $price->currency_code }} {{ number_format((float)$price->amount,2) }}@if(!$loop->last) · @endif @endforeach</p>
@if($product->images->first())<img src="{{ asset($product->images->first()->path) }}" alt="" style="max-width:130px;max-height:100px;object-fit:cover">@endif
<div style="margin-top:12px"><form method="post" action="{{ route('admin.products.approve',$product) }}" style="display:inline">@csrf<button class="btn" type="submit">{{ __('تأیید و انتشار') }}</button></form>
<form method="post" action="{{ route('admin.products.reject',$product) }}" style="display:inline">@csrf<input name="reason" minlength="5" maxlength="1000" required placeholder="{{ __("دلیل رد محصول") }}"><button class="btn danger" type="submit">{{ __('رد محصول') }}</button></form></div>
</article>
@empty<p class="muted">{{ __("محصولی در انتظار بررسی نیست.") }}</p>@endforelse
{{ $products->links() }}
</section></main><script src="{{ asset('js/nexora-theme.js') }}" defer></script></body></html>

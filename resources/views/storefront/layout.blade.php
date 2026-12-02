<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(), 0, 2), ['fa', 'ar', 'he', 'ur'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'NEXORA GLOBAL — بازار جهانی')</title>
    @stack('meta')
    <style>
        *{box-sizing:border-box}body{margin:0;background:#f5f7fb;color:#172334;font-family:system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;line-height:1.55}html[dir="rtl"] body{font-family:Tahoma,"Segoe UI",sans-serif}html[dir="rtl"] .header-inner,html[dir="rtl"] .footer-inner{direction:rtl}html[dir="rtl"] .nav,html[dir="rtl"] .footer-links{direction:rtl}
        a{color:inherit;text-decoration:none}.site-header{background:#142238;color:#fff}.header-inner{max-width:1200px;margin:auto;padding:16px 20px;display:flex;align-items:center;justify-content:space-between;gap:18px;flex-wrap:wrap}
        .brand{font-weight:800;font-size:21px;letter-spacing:.04em}.nav{display:flex;align-items:center;gap:18px;flex-wrap:wrap}.nav a{color:#eef4ff}.nav a:hover,.footer-links a:hover{text-decoration:underline}
        select{padding:9px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;color:#172334;max-width:100%}.container{max-width:1200px;margin:0 auto;padding:0 20px}
        .site-footer{margin-top:60px;background:#101c2d;color:#d9e2ef;padding:32px 0}.footer-inner{display:flex;justify-content:space-between;gap:24px;flex-wrap:wrap}.footer-links{display:flex;gap:14px;flex-wrap:wrap}
        .muted{color:#68778a}.button{display:inline-block;background:#1763ad;color:white;padding:11px 18px;border-radius:8px;font-weight:650}.button:hover{background:#104d8a}
        @media(max-width:600px){.header-inner{align-items:flex-start}.nav{gap:12px}.brand{width:100%}}
    </style>
    <link rel="stylesheet" href="{{ asset('css/nexora-theme.css') }}">
    <link rel="stylesheet" href="{{ asset('css/nexora-commerce.css') }}">
    @stack('styles')
</head>
<body>
@unless(request()->routeIs('home'))
<header class="site-header">
    <div class="header-inner">
        <a class="brand" href="{{ route('home') }}">NEXORA GLOBAL</a>
        <nav class="nav" aria-label="{{ __('منوی اصلی') }}">
            @foreach($headerMenus as $item)
                <a href="{{ $item->url }}">{{ $item->label }}</a>
                @foreach($allMenus->get('header', collect())->where('parent_id', $item->id) as $child)
                    <a href="{{ $child->url }}">{{ $child->label }}</a>
                @endforeach
            @endforeach
            <a href="{{ route('catalog.index') }}">@if(in_array(substr(app()->getLocale(),0,2),['fa','ar'],true)) محصولات @else Products @endif</a>
            @auth
                <a href="{{ route('cart.index') }}">{{ __('سبد خرید') }}</a>
                <a href="{{ route('orders.index') }}">{{ __('سفارش‌های من') }}</a>
                @if(auth()->user()->hasRole('super-admin'))<a href="{{ route('admin.dashboard') }}">{{ __('مدیریت') }}</a>
                @elseif(auth()->user()->hasRole('vendor'))<a href="{{ route('vendor.products.index') }}">{{ __('پنل فروشنده') }}</a>@endif
            @else
                <a href="{{ route('login') }}">{{ __('ورود') }}</a>
            @endauth
            @if($locales->isNotEmpty())
                <form method="post" action="{{ route('locale.switch') }}">@csrf
                    <select name="locale" aria-label="{{ __('زبان') }}" onchange="this.form.submit()">
                        @foreach($locales as $locale)<option value="{{ $locale->code }}" @selected(app()->getLocale()===$locale->code)>{{ $locale->native_name }}</option>@endforeach
                    </select>
                </form>
            @endif
            <button class="theme-toggle" type="button" data-theme-toggle aria-pressed="false"><span aria-hidden="true">◐</span><span data-theme-label>حالت تیره</span></button>
        </nav>
    </div>
</header>
@endunless
@yield('content')
<footer class="site-footer">
    <div class="container footer-inner">
        <div><strong>NEXORA GLOBAL</strong><p class="muted" style="color:#aab8ca">{{ __('بازار جهانی برای خریداران و فروشندگان مستقل.') }}</p></div>
        <nav class="footer-links" aria-label="{{ __('منوی پایین صفحه') }}">
            @foreach($footerMenus as $item)<a href="{{ $item->url }}">{{ $item->label }}</a>@endforeach
            @foreach($footerPages as $page)
                @php($pageTranslation = $page->translations->firstWhere('locale', app()->getLocale()) ?? $page->translations->firstWhere('locale', config('app.fallback_locale', 'en')))
                @if($pageTranslation)<a href="{{ route('cms.pages.show', $page->slug) }}">{{ $pageTranslation->title }}</a>@endif
            @endforeach
        </nav>
    </div>
</footer>
<script src="{{ asset('js/nexora-theme.js') }}" defer></script>
</body>
</html>

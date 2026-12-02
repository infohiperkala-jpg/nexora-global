@extends('storefront.layout')

@section('title', __('NEXORA GLOBAL — بازار جهانی'))

@push('styles')
<style>
.home-editorial{padding-top:clamp(34px,6vw,82px)}
.home-hero{display:grid;grid-template-columns:minmax(0,1.05fr) minmax(320px,.95fr);gap:clamp(28px,6vw,88px);align-items:center;min-height:500px;padding-bottom:72px}
.home-kicker,.eyebrow{display:flex;align-items:center;gap:10px;color:var(--nx-muted);font-size:11px;font-weight:750;letter-spacing:.14em;text-transform:uppercase}
.home-kicker:before{content:"";width:28px;height:2px;background:var(--nx-accent)}
.home-title{font-size:clamp(48px,7vw,92px);line-height:.99;letter-spacing:-.065em;font-weight:780;max-width:760px;margin:25px 0}
.home-title em{font-style:normal;color:var(--nx-brand);text-decoration:underline;text-decoration-color:var(--nx-accent);text-decoration-thickness:7px;text-underline-offset:8px}
.home-lead{font-size:16px;line-height:2;color:var(--nx-muted);max-width:550px}
.home-search{display:flex;max-width:610px;gap:9px;margin-top:30px}
.home-search input{flex:1;min-width:0;padding:16px 20px;border:1px solid var(--nx-line);border-radius:3px;background:var(--nx-surface);color:var(--nx-ink);font:inherit}
.home-search button{border:0;border-radius:3px;cursor:pointer;font:inherit;font-weight:700;padding:0 24px}
.home-hero-art{position:relative;min-height:440px;background:var(--nx-surface-2);overflow:hidden}
.home-hero-art img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.home-art-placeholder{position:absolute;inset:0;background:linear-gradient(145deg,#173e47 0%,#233a42 55%,#c7f36b 55%,#c7f36b 56%,#d9ddd4 56%);display:flex;align-items:flex-end;padding:28px;color:#fff}
.home-art-placeholder strong{font-size:clamp(26px,3vw,42px);line-height:1.05;max-width:260px;letter-spacing:-.04em}
.home-art-caption{position:absolute;inset-inline-end:18px;top:18px;background:var(--nx-accent);color:#152329;padding:10px 13px;font-size:10px;font-weight:800;letter-spacing:.12em;text-transform:uppercase}
.home-index{display:flex;justify-content:space-between;align-items:center;gap:16px;border-top:1px solid var(--nx-line);border-bottom:1px solid var(--nx-line);padding:19px 0;color:var(--nx-muted);font-size:12px}
.home-index strong{color:var(--nx-ink);font-size:13px}
.home-section{padding:68px 0 22px}
.home-section-head{display:flex;justify-content:space-between;align-items:end;gap:18px;margin-bottom:26px}
.home-section-head h2{font-size:clamp(28px,4vw,48px);letter-spacing:-.05em;line-height:1.05;margin:10px 0 0}
.home-section-head a{font-size:12px;font-weight:750;border-bottom:1px solid var(--nx-accent);padding-bottom:5px;white-space:nowrap}
.home-category-list{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));border-top:1px solid var(--nx-line);border-bottom:1px solid var(--nx-line)}
.home-category{padding:22px 18px 22px 0;border-inline-end:1px solid var(--nx-line);min-height:115px;display:flex;flex-direction:column;justify-content:space-between;gap:15px;transition:background .2s}
.home-category:hover{background:var(--nx-surface-2)}
.home-category span:first-child{font-size:16px;font-weight:750}
.home-category span:last-child{font-size:11px;color:var(--nx-muted)}
.home-product-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px}
.home-product{min-width:0}
.home-product-visual{position:relative;aspect-ratio:4/4.5;background:var(--nx-surface-2);overflow:hidden}
.home-product-visual img{width:100%;height:100%;object-fit:cover;transition:transform .5s}
.home-product:hover img{transform:scale(1.04)}
.home-product-index{position:absolute;top:12px;inset-inline-start:12px;background:var(--nx-bg);color:var(--nx-ink);font-size:10px;padding:5px 8px}
.home-product-info{padding:14px 0;border-bottom:1px solid var(--nx-line)}
.home-product-info h3{font-size:14px;line-height:1.5;margin:0 0 7px}
.home-product-info p{font-size:11px;color:var(--nx-muted);margin:0}
.home-product-price{font-size:14px;font-weight:800;margin-top:12px}
.home-empty{padding:30px 0;color:var(--nx-muted);border-top:1px solid var(--nx-line);border-bottom:1px solid var(--nx-line)}
.home-cta{margin-top:76px;background:var(--nx-accent);color:#142329;padding:clamp(28px,5vw,58px);display:flex;justify-content:space-between;align-items:end;gap:25px}
.home-cta h2{font-size:clamp(30px,5vw,58px);line-height:1;letter-spacing:-.055em;max-width:650px;margin:12px 0 0}
.home-cta a{background:#142329;color:#fff;padding:14px 22px;font-size:12px;font-weight:750;white-space:nowrap}
@media(max-width:900px){.home-hero{grid-template-columns:1fr;min-height:0}.home-hero-art{min-height:350px}.home-product-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:560px){.home-editorial{padding-top:22px}.home-title{font-size:clamp(43px,13vw,64px)}.home-hero{padding-bottom:40px}.home-hero-art{min-height:260px}.home-search{flex-direction:column}.home-search button{min-height:48px}.home-index{align-items:flex-start;flex-direction:column}.home-section{padding-top:48px}.home-section-head{align-items:flex-start;flex-direction:column}.home-category-list{grid-template-columns:repeat(2,minmax(0,1fr))}.home-category{padding:16px 10px;min-height:100px}.home-cta{align-items:flex-start;flex-direction:column}.home-cta a{white-space:normal}}
</style>
@endpush

@section('content')
<main class="container home-editorial">
    @php($leadBanner = $banners->first())
    @php($leadTranslation = $leadBanner ? ($leadBanner->translations->firstWhere('locale', app()->getLocale()) ?? $leadBanner->translations->firstWhere('locale', config('app.fallback_locale', 'en'))) : null)
    <section class="home-hero">
        <div>
            <div class="home-kicker">{{ __('NEXORA GLOBAL / تجارت فرامرزی') }}</div>
            <h1 class="home-title">{{ __('بازار جهان،') }} <em>{{ __('فرصت‌های بی‌مرز') }}</em></h1>
            <p class="home-lead">{{ __('محصولات و تأمین‌کنندگان بازارهای مختلف را در یک فضای شفاف پیدا کنید؛ مقایسه کنید، ارتباط بگیرید و تجارت خود را توسعه دهید.') }}</p>
            <form class="home-search" method="get" action="{{ route('catalog.index') }}">
                <input type="search" name="q" maxlength="120" placeholder="{{ __('نام محصول، برند یا شناسه کالا') }}" aria-label="{{ __('جستجوی محصولات') }}">
                <button class="button" type="submit">{{ __('جستجو در بازار') }}</button>
            </form>
        </div>
        <div class="home-hero-art">
            @if($leadBanner?->image_path)
                <img src="{{ asset($leadBanner->image_path) }}" alt="{{ $leadTranslation?->title ?? __('بازار جهانی نکسورا') }}">
            @else
                <div class="home-art-placeholder"><strong>{{ __('تجارت جهانی، با دیدی روشن‌تر') }}</strong></div>
            @endif
            <div class="home-art-caption">{{ $leadTranslation?->title ?? 'GLOBAL SOURCING / NEXORA' }}</div>
        </div>
    </section>

    <div class="home-index">
        <strong>{{ __('یک نقطه شروع برای بازارهای بیشتر') }}</strong>
        <span>{{ __('کشف محصول') }}　/　{{ __('مقایسه قیمت') }}　/　{{ __('ارتباط با فروشنده') }}</span>
    </div>

    <section class="home-section">
        <div class="home-section-head">
            <div><div class="eyebrow">{{ __('01 / دسته‌بندی‌ها') }}</div><h2>{{ __('از کجا شروع می‌کنید؟') }}</h2></div>
            <a href="{{ route('catalog.index') }}">{{ __('مشاهده همه محصولات') }} ↗</a>
        </div>
        @if($categories->isNotEmpty())
            <div class="home-category-list">
                @foreach($categories as $category)
                    <a class="home-category" href="{{ route('catalog.index', ['category' => $category->id]) }}">
                        <span>{{ $category->localized_name }}</span>
                        <span>{{ $category->children->isNotEmpty() ? $category->children->take(3)->map(fn ($child) => $child->localized_name)->implode(' · ') : __('مشاهده محصولات') }}　↗</span>
                    </a>
                @endforeach
            </div>
        @else
            <div class="home-empty">{{ __('دسته‌بندی‌ها پس از فعال‌سازی توسط مدیر بازار در این بخش نمایش داده می‌شوند.') }}</div>
        @endif
    </section>

    <section class="home-section">
        <div class="home-section-head">
            <div><div class="eyebrow">{{ __('02 / تازه‌های بازار') }}</div><h2>{{ __('محصولات تازه منتشرشده') }}</h2></div>
            <a href="{{ route('catalog.index') }}">{{ __('رفتن به فهرست محصولات') }} ↗</a>
        </div>
        @if($products->isNotEmpty())
            <div class="home-product-grid">
                @foreach($products->take(8) as $product)
                    <article class="home-product">
                        <a href="{{ route('catalog.show', $product) }}">
                            <div class="home-product-visual">
                                <span class="home-product-index">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                                @if($product->images->first())
                                    <img src="{{ asset($product->images->first()->path) }}" alt="{{ $product->images->first()->alt_text ?? $product->localized_name }}" loading="lazy">
                                @else
                                    <div class="home-art-placeholder"><strong>{{ __('NEXORA / PRODUCT') }}</strong></div>
                                @endif
                            </div>
                            <div class="home-product-info">
                                <h3>{{ $product->localized_name }}</h3>
                                <p>{{ $product->store->name ?? __('فروشنده بازار') }} · {{ $product->category?->localized_name ?? __('عمومی') }}</p>
                                @if($product->prices->isNotEmpty())
                                    <div class="home-product-price">{{ $product->prices->first()->currency_code }} {{ number_format((float) $product->prices->first()->amount, 2) }}</div>
                                @else
                                    <div class="home-product-price">{{ __('استعلام قیمت') }}</div>
                                @endif
                            </div>
                        </a>
                    </article>
                @endforeach
            </div>
        @else
            <div class="home-empty">{{ __('هنوز محصول تأییدشده‌ای منتشر نشده است. محصولات جدید پس از بررسی در این بخش نمایش داده می‌شوند.') }}</div>
        @endif
    </section>

    <section class="home-cta">
        <div><div class="eyebrow">{{ __('NEXORA GLOBAL / شروع همکاری') }}</div><h2>{{ __('فرصت بعدی شما، شاید در بازار بعدی باشد.') }}</h2></div>
        <a href="{{ route('catalog.index') }}">{{ __('اکنون بازار را کاوش کنید') }} ↗</a>
    </section>
</main>
@endsection

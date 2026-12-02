@extends('storefront.layout')

@section('title', 'NEXORA GLOBAL — {{ __('Discover products worldwide') }}')

@push('styles')
<style>
.hero{padding:34px 0 22px}.hero h1{font-size:clamp(30px,5vw,52px);line-height:1.1;margin:0 0 12px;max-width:760px}.hero p{font-size:18px;max-width:650px}
.search-bar{display:flex;gap:10px;max-width:720px;margin-top:22px}.search-bar input{flex:1;min-width:0;padding:13px 15px;border:1px solid #cbd5e1;border-radius:9px;font:inherit}.search-bar button{border:0;cursor:pointer;font:inherit}
.section{padding:28px 0}.section-heading{display:flex;justify-content:space-between;align-items:center;gap:16px;margin-bottom:16px}.section-heading h2{margin:0;font-size:25px}
.banner-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px}.banner{position:relative;overflow:hidden;min-height:220px;border-radius:16px;background:linear-gradient(120deg,#193c63,#2678ae);color:#fff;display:flex;align-items:flex-end}.banner img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}.banner:after{content:"";position:absolute;inset:0;background:linear-gradient(0deg,rgba(8,20,38,.85),rgba(8,20,38,.05))}.banner-copy{position:relative;z-index:1;padding:22px;max-width:650px}.banner-copy h2{font-size:25px;margin:0 0 5px}.banner-copy p{margin:0 0 12px}.banner-copy .button{background:#fff;color:#173b60}
.category-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px}.category-card{background:#fff;border:1px solid #e3e8ef;border-radius:12px;padding:17px;display:block;font-weight:650}.category-card:hover{border-color:#7ba9d5;transform:translateY(-1px)}
.product-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:16px}.product-card{background:#fff;border:1px solid #e3e8ef;border-radius:13px;overflow:hidden}.product-card img,.product-placeholder{display:block;width:100%;height:190px;object-fit:cover;background:#edf1f6}.product-placeholder{display:grid;place-items:center;color:#718096}.product-info{padding:14px}.product-name{display:block;font-weight:700;min-height:48px}.product-meta{font-size:13px;color:#718096;margin-top:6px}.product-price{font-weight:750;margin-top:9px}.empty-state{background:white;border:1px dashed #cbd5e1;border-radius:12px;padding:30px;text-align:center;color:#68778a}
@media(max-width:560px){.search-bar{flex-direction:column}.section-heading{align-items:flex-start;flex-direction:column}}
</style>
@endpush

@section('content')
<main class="container">
    <section class="hero">
        <h1>{{ __('محصولاتی از سراسر جهان کشف کنید') }}</h1>
        <p class="muted">{{ __('فروشگاه‌های مستقل را بررسی کنید، پیشنهادها را مقایسه کنید و با فروشندگان بازارهای مختلف ارتباط بگیرید.') }}</p>
        <form class="search-bar" method="get" action="{{ route('catalog.index') }}">
            <input type="search" name="q" maxlength="120" placeholder="{{ __('{{ __('جستجوی محصولات') }}, brands or SKU') }}" aria-label="{{ __('جستجوی محصولات') }}">
            <button class="button" type="submit">{{ __('جستجوی محصولات') }}</button>
        </form>
    </section>

    @if($banners->isخیرtEmpty())
        <section class="section" aria-label="{{ __('{{ __('کمپین ویژه') }}s') }}">
            <div class="banner-grid">
                @foreach($banners as $banner)
                    @php($translation = $banner->translations->firstWhere('locale', app()->getLocale()) ?? $banner->translations->firstWhere('locale', config('app.fallback_locale', 'en')))
                    <article class="banner">
                        @if($banner->image_path)<img src="{{ asset($banner->image_path) }}" alt="{{ $translation?->title ?? '{{ __('کمپین ویژه') }}' }}" loading="lazy">@endif
                        <div class="banner-copy">
                            @if($translation?->title)<h2>{{ $translation->title }}</h2>@endif
                            @if($translation?->subtitle)<p>{{ $translation->subtitle }}</p>@endif
                            @if($banner->target_url && $translation?->button_label)
                                <a class="button" href="{{ $banner->target_url }}">{{ $translation->button_label }}</a>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    <section class="section">
        <div class="section-heading"><h2>{{ __('دسته‌بندی‌ها را ببینید') }}</h2><a href="{{ route('catalog.index') }}">{{ __('مشاهده همه محصولات') }} →</a></div>
        @if($categories->isخیرtEmpty())
            <div class="category-grid">
                @foreach($categories as $category)
                    <a class="category-card" href="{{ route('catalog.index', ['category' => $category->id]) }}">
                        {{ $category->localized_name }}
                        @if($category->children->isخیرtEmpty())
                            <div class="muted" style="font-size:12px;font-weight:400;margin-top:5px">{{ $category->children->take(3)->map(fn ($child) => $child->localized_name)->implode(' · ') }}</div>
                        @endif
                    </a>
                @endforeach
            </div>
        @else
            <div class="empty-state">{{ __('دسته‌بندی‌ها پس از فعال‌سازی توسط مدیر بازار در این بخش نمایش داده می‌شوند.') }}</div>
        @endif
    </section>

    <section class="section">
        <div class="section-heading"><h2>{{ __('محصولات تازه منتشرشده') }}</h2><a href="{{ route('catalog.index') }}">{{ __('مشاهده فهرست محصولات') }} →</a></div>
        @if($products->isخیرtEmpty())
            <div class="product-grid">
                @foreach($products as $product)
                    <article class="product-card">
                        <a href="{{ route('catalog.show', $product) }}">
                            @if($product->images->first())
                                <img src="{{ asset($product->images->first()->path) }}" alt="{{ $product->images->first()->alt_text ?? $product->localized_name }}" loading="lazy">
                            @else
                                <div class="product-placeholder">{{ __('تصویر به‌زودی اضافه می‌شود') }}</div>
                            @endif
                            <div class="product-info">
                                <span class="product-name">{{ $product->localized_name }}</span>
                                <div class="product-meta">{{ $product->store->name ?? 'فروشنده بازار' }} · {{ $product->category?->localized_name ?? 'عمومی' }}</div>
                                @if($product->prices->isخیرtEmpty())
                                    <div class="product-price">
                                        @foreach($product->prices->take(2) as $price)
                                            {{ $price->currency_code }} {{ number_format((float) $price->amount, 2) }}@if(!$loop->last)<br>@endif
                                        @endforeach
                                    </div>
                                @else
                                    <div class="product-meta">برای اطلاع از قیمت با فروشنده تماس بگیرید</div>
                                @endif
                            </div>
                        </a>
                    </article>
                @endforeach
            </div>
        @else
            <div class="empty-state">هنوز محصول تأییدشده‌ای منتشر نشده است. محصولات جدید پس از بررسی در این بخش نمایش داده می‌شوند.</div>
        @endif
    </section>
</main>
@endsection

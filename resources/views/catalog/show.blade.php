@extends('storefront.layout')

@section('title', ($product->meta_title ?: $product->localized_name).' — NEXORA GLOBAL')

@push('meta')
    @if($product->meta_description)<meta name="description" content="{{ $product->meta_description }}">@endif
@endpush

@push('styles')
<style>
.breadcrumbs{padding:20px 0;color:var(--nx-muted);font-size:13px}.breadcrumbs a{text-decoration:underline}
.product-detail{display:grid;grid-template-columns:minmax(0,1.1fr) minmax(300px,.9fr);gap:22px;align-items:start;padding-bottom:25px}
.panel{background:var(--nx-surface);color:var(--nx-ink);border:1px solid var(--nx-line);border-radius:var(--nx-radius);padding:clamp(16px,2.4vw,28px);min-width:0;box-shadow:var(--nx-shadow)}
.gallery-main{width:100%;height:min(54vw,560px);min-height:280px;object-fit:contain;background:var(--nx-surface-2);border-radius:calc(var(--nx-radius) - 6px)}
.gallery-thumbs{display:grid;grid-template-columns:repeat(auto-fill,minmax(76px,1fr));gap:9px;margin-top:12px}
.gallery-thumbs img{width:100%;height:100%;object-fit:cover;background:var(--nx-surface-2)}
.no-image{min-height:320px;display:grid;place-items:center;background:var(--nx-surface-2);border-radius:calc(var(--nx-radius) - 6px);color:var(--nx-muted)}
.product-category{color:var(--nx-muted);font-size:13px}.product-title{font-size:clamp(25px,4vw,36px);line-height:1.2;margin:9px 0 12px}.short-description{color:var(--nx-muted);line-height:1.9}
.price-list{display:grid;gap:10px;margin:20px 0}.price-row{display:flex;justify-content:space-between;gap:12px;padding:14px;background:var(--nx-surface-2);color:var(--nx-ink);border:1px solid var(--nx-line);border-radius:12px}.price-value{font-size:18px;font-weight:750}.compare-price{color:var(--nx-muted);font-size:13px;font-weight:400}.detail-meta{font-size:13px;color:var(--nx-muted);margin-top:13px}.stock{display:inline-block;background:#e8f5ed;color:#17663a;padding:5px 9px;border-radius:20px;font-size:12px;font-weight:650}.stock-unavailable{background:#fce8e8;color:#9b2424}
.spec-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin-top:15px}.spec{padding:14px;background:var(--nx-surface-2);color:var(--nx-ink);border:1px solid var(--nx-line);border-radius:12px;overflow-wrap:anywhere}.spec strong{display:block;font-size:12px;color:var(--nx-muted);margin-bottom:4px}.description{white-space:pre-line;overflow-wrap:anywhere;line-height:1.8}
@media(max-width:760px){.product-detail{grid-template-columns:1fr}.gallery-main{height:340px}.panel{padding:15px}}
@media(max-width:440px){.spec-grid{grid-template-columns:1fr}.gallery-main{height:270px;min-height:220px}}
.gallery-thumbs{display:flex;flex-wrap:wrap;gap:9px;margin-top:14px}
.gallery-thumb{width:78px;height:78px;padding:3px;border:1px solid var(--nx-line);border-radius:10px;background:var(--nx-surface);cursor:pointer;opacity:.76;overflow:hidden}
.gallery-thumb[aria-pressed="true"],.gallery-thumb:hover{opacity:1;border:2px solid var(--nx-accent)}
.gallery-thumb img{display:block;width:100%;height:100%;object-fit:cover}
.gallery-thumb:focus-visible{outline:3px solid var(--nx-accent);outline-offset:3px}

.product-purchase-list{display:grid;gap:12px;margin-top:20px}
.product-purchase-form{display:flex;align-items:end;gap:12px;flex-wrap:wrap;border-top:1px solid var(--nx-line);padding-top:16px}
.product-field{display:grid;gap:6px;color:var(--nx-muted);font-size:12px;font-weight:650}
.product-field select,.product-field input{display:block;min-height:44px;padding:9px 12px;border:1px solid var(--nx-line);border-radius:10px;background:var(--nx-surface-2);color:var(--nx-ink);font:inherit}
.product-field input[type=number]{width:124px}
.product-detail .button{cursor:pointer}
@media(max-width:760px){.product-detail{gap:14px}.gallery-main{height:min(100vw,420px);min-height:240px}}

.variant-picker{margin:22px 0 8px;padding:18px 0;border-top:1px solid var(--nx-line);border-bottom:1px solid var(--nx-line)}
.variant-picker-title{display:block;margin-bottom:12px;font-size:14px;color:var(--nx-ink)}
.variant-options{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:9px}
.variant-option{display:block;cursor:pointer}
.variant-option>input{position:absolute;opacity:0;pointer-events:none}
.variant-option-content{display:flex;align-items:center;gap:11px;min-height:66px;padding:11px 12px;border:1px solid var(--nx-line);background:var(--nx-surface);color:var(--nx-ink);transition:border-color .15s,background .15s}
.variant-option>input:checked+.variant-option-content{border:2px solid var(--nx-accent);background:var(--nx-surface-2);padding:10px 11px}
.variant-option>input:focus-visible+.variant-option-content{outline:3px solid var(--nx-accent);outline-offset:3px}
.variant-swatch{flex:0 0 25px;width:25px;height:25px;border-radius:50%;background:var(--variant-swatch);border:1px solid rgba(128,128,128,.45);box-shadow:inset 0 0 0 2px rgba(255,255,255,.22)}
.variant-option-copy{display:grid;gap:3px;min-width:0}.variant-image{width:48px;height:48px;flex:0 0 48px;object-fit:contain;border-radius:8px;background:var(--nx-surface-2)}
.variant-option-copy strong{font-size:13px}
.variant-option-copy small{font-size:11px;color:var(--nx-muted)}
.variant-stock{margin-inline-start:auto;white-space:nowrap;font-size:11px;color:var(--nx-muted)}

.variant-final-price{display:block;width:100%;color:var(--nx-ink);font-size:13px;font-weight:700;padding-inline-start:4px}
.product-purchase-form button:disabled{opacity:.48;cursor:not-allowed}
</style>
@endpush

@section('content')
<main class="container">
    <nav class="breadcrumbs" aria-label="مسیر راهنما">
        <a href="{{ route('home') }}">خانه</a> /
        <a href="{{ route('catalog.index') }}">محصولات</a> /
        <span>{{ $product->localized_name }}</span>
    </nav>

    <div class="product-detail">
        <section class="panel" aria-label="تصاویر محصول">
            @if($product->images->isNotEmpty())
                <img class="gallery-main" data-gallery-main src="{{ asset($product->images->first()->path) }}" alt="{{ $product->images->first()->alt_text ?? $product->localized_name }}">
                @if($product->images->count() > 1)
                    <div class="gallery-thumbs">
                        @foreach($product->images->skip(1) as $image)
                            <button class="gallery-thumb" type="button" data-gallery-thumb data-image="{{ asset($image->path) }}" data-alt="{{ $image->alt_text ?? $product->localized_name }}" aria-label="نمایش تصویر دیگر"><img src="{{ asset($image->path) }}" alt="" loading="lazy"></button>
                        @endforeach
                    </div>
                @endif
            @else
                <div class="no-image">تصویری برای این محصول موجود نیست</div>
            @endif
        </section>

        <section class="panel">
            <div class="product-category">{{ $product->category?->localized_name ?? 'محصول فروشگاه' }} · {{ ['new'=>'نو','used'=>'دست‌دوم','refurbished'=>'بازسازی‌شده'][$product->condition] ?? $product->condition }}</div>
            <h1 class="product-title">{{ $product->localized_name }}</h1>
            @php($localized = $product->translations->firstWhere('locale', app()->getLocale()))
            @if($localized?->short_description || $product->short_description)
                <p class="short-description">{{ $localized?->short_description ?? $product->short_description }}</p>
            @endif

            @if($product->prices->isNotEmpty())
                <div class="price-list" aria-label="قیمت‌های موجود">
                    @foreach($product->prices as $price)
                        <div class="price-row">
                            <div><strong>{{ $price->currency_code }}</strong>
                                @if($price->minimum_order_quantity > 1)
                                    <div class="detail-meta">حداقل سفارش: {{ rtrim(rtrim(number_format((float) $price->minimum_order_quantity, 3), '0'), '.') }}</div>
                                @endif
                            </div>
                            <div class="price-value">
                                {{ number_format((float) $price->amount, 2) }}
                                @if($price->compare_at_amount && (float) $price->compare_at_amount > (float) $price->amount)
                                    <div class="compare-price"><s>{{ number_format((float) $price->compare_at_amount, 2) }}</s></div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <p class="detail-meta">برای اطلاع از قیمت با فروشنده تماس بگیرید.</p>
            @endif

            <p class="detail-meta">فروشنده: {{ $product->store->name ?? 'فروشنده بازار' }} · {{ $product->store?->vendorProfile?->country_code ?? 'بین‌المللی' }}</p>
            @php
                $activeVariants = $product->variants->where('is_active', true);
                $availableVariants = $activeVariants->filter(fn ($variant) => ! $product->track_inventory || $variant->stock_quantity > 0);
                $hasVariants = $product->variants->isNotEmpty();
                $canPurchase = $hasVariants ? $availableVariants->isNotEmpty() : (! $product->track_inventory || $product->stock_quantity > 0);
            @endphp
            @if($product->track_inventory)
                <p><span class="stock {{ $canPurchase ? '' : 'stock-unavailable' }}">{{ $canPurchase ? 'موجود' : 'ناموجود' }}</span></p>
            @endif
            @if($hasVariants)
                <div class="variant-picker" data-variant-picker data-required="{{ $canPurchase ? 'true' : 'false' }}">
                    <strong class="variant-picker-title">انتخاب رنگ و مدل</strong>
                    @if($availableVariants->isNotEmpty())
                    <div class="variant-options">
                        @foreach($availableVariants as $variant)
                                @php
                                    $variantOptions = is_array($variant->options) ? $variant->options : [];
                                    $variantColor = $variantOptions['color'] ?? null;
                                    $colorMap = ['مشکی'=>'#202124','black'=>'#202124','سفید'=>'#f5f5f2','white'=>'#f5f5f2','آبی'=>'#2563eb','blue'=>'#2563eb','سرمه‌ای'=>'#172554','navy'=>'#172554','قرمز'=>'#dc2626','red'=>'#dc2626','سبز'=>'#16a34a','green'=>'#16a34a','طلایی'=>'#c69c35','gold'=>'#c69c35','نقره‌ای'=>'#a8adb5','silver'=>'#a8adb5','بنفش'=>'#9333ea','purple'=>'#9333ea','صورتی'=>'#ec4899','pink'=>'#ec4899','خاکستری'=>'#737373','gray'=>'#737373','grey'=>'#737373'];
                                    $swatchColor = $variantColor ? ($colorMap[mb_strtolower($variantColor)] ?? '#9ca3af') : null;
                                @endphp
                                <label class="variant-option">
                                    <input type="radio" name="product_variant_id" value="{{ $variant->id }}" required data-variant-radio data-variant-price="{{ number_format((float) $variant->price_adjustment, 6, '.', '') }}" data-variant-image="{{ $variant->image_path ? asset('storage/'.$variant->image_path) : '' }}">
                                    <span class="variant-option-content">
                                        @if($variant->image_path)<img class="variant-image" src="{{ asset('storage/'.$variant->image_path) }}" alt="" loading="lazy">@endif
                                        @if($variantColor)
                                            <span class="variant-swatch" style="--variant-swatch: {{ $swatchColor }}" aria-hidden="true"></span>
                                        @endif
                                        <span class="variant-option-copy">
                                            <strong>{{ $variantColor ?: $variant->name }}</strong>
                                            <small>{{ collect($variantOptions)->except('color')->map(fn($value, $key) => $value)->implode(' · ') ?: $variant->sku }}</small>
                                            @if((float) $variant->price_adjustment !== 0)
                                                <small>تغییر قیمت: {{ number_format((float) $variant->price_adjustment, 2) }}</small>
                                            @endif
                                        </span>
                                        <span class="variant-stock">{{ $product->track_inventory ? $variant->stock_quantity.' عدد' : 'موجود' }}</span>
                                    </span>
                                </label>
                        @endforeach
                    </div>
                    @else
                        <p class="detail-meta">در حال حاضر هیچ‌یک از مدل‌ها موجود نیست.</p>
                    @endif
                </div>
            @endif
            @auth
                @if($product->prices->isNotEmpty() && $canPurchase)
                    <div class="product-purchase-list">
                        @foreach($product->prices as $price)
                            <form class="product-purchase-form" method="post" action="{{ route('cart.items.add') }}">
                                @csrf
                                <input type="hidden" name="product_id" value="{{ $product->id }}">
                                <input type="hidden" name="currency" value="{{ $price->currency_code }}">
                                @if($product->variants->isNotEmpty())
                                    <input type="hidden" name="product_variant_id" value="" data-selected-variant>
                                @endif
                                <label class="product-field">تعداد
                                    <input type="number" name="quantity" min="{{ $price->minimum_order_quantity }}" step="{{ $price->quantity_step }}" value="{{ $price->minimum_order_quantity }}" required>
                                </label>
                                <button class="button" type="submit" @disabled($hasVariants)>افزودن به سبد خرید · {{ $price->currency_code }}</button>
                                <span class="variant-final-price" data-variant-final-price data-base-price="{{ number_format((float) $price->amount, 6, '.', '') }}" data-currency="{{ $price->currency_code }}" aria-live="polite">{{ $price->currency_code }} {{ number_format((float) $price->amount, 2) }}</span>
                            </form>
                        @endforeach
                    </div>
                @endif
            @else
                <p class="detail-meta"><a href="{{ route('login') }}">ورود</a> برای افزودن این محصول به سبد خرید.</p>
            @endauth
            @if($product->product_type === 'physical' && $product->weight_kg)
                <p class="detail-meta">وزن: {{ number_format((float) $product->weight_kg, 3) }} کیلوگرم</p>
            @endif
        </section>
    </div>

    <section class="panel">
        <h2>توضیحات محصول</h2>
        <div class="description">{{ $product->localized_description ?: 'توضیحات تکمیلی برای این محصول ثبت نشده است.' }}</div>

        @if(is_array($product->attributes) && count($product->attributes))
            <h2>مشخصات فنی</h2>
            <div class="spec-grid">
                @foreach($product->attributes as $key => $value)
                    <div class="spec">
                        <strong>{{ ['color'=>'رنگ','size'=>'اندازه','model'=>'مدل','material'=>'جنس','warranty_months'=>'مدت ضمانت'][$key] ?? str_replace('_', ' ', ucfirst($key)) }}</strong>
                        {{ is_scalar($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE) }}
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</main>
<script>
document.addEventListener("click", function (event) {
    const thumb = event.target.closest("[data-gallery-thumb]");
    if (!thumb) return;
    const gallery = thumb.closest(".panel");
    const main = gallery && gallery.querySelector("[data-gallery-main]");
    if (!main) return;
    main.src = thumb.dataset.image;
    main.alt = thumb.dataset.alt || "";
    gallery.querySelectorAll("[data-gallery-thumb]").forEach((item) => item.setAttribute("aria-pressed", String(item === thumb)));
});

document.addEventListener("change", function (event) {
    const radio = event.target.closest("[data-variant-radio]");
    if (!radio) return;
    const picker = radio.closest("[data-variant-picker]");
    if (!picker) return;
    const variantId = radio.value;
    const variantAdjustment = Number(radio.dataset.variantPrice || 0);
    const variantImage = radio.dataset.variantImage || "";
    if (variantImage) {
        const mainImage = document.querySelector("[data-gallery-main]");
        if (mainImage) mainImage.src = variantImage;
    }
    document.querySelectorAll(".product-purchase-form").forEach((form) => {
        const hidden = form.querySelector("[data-selected-variant]");
        const price = form.querySelector("[data-variant-final-price]");
        const button = form.querySelector('button[type="submit"]');
        if (hidden) hidden.value = variantId;
        if (price) {
            const amount = Number(price.dataset.basePrice || 0) + variantAdjustment;
            const formatted = new Intl.NumberFormat(document.documentElement.lang || "fa-IR", {minimumFractionDigits: 2, maximumFractionDigits: 2}).format(amount);
            price.textContent = price.dataset.currency + " " + formatted;
        }
        if (button) button.disabled = false;
    });
});

document.addEventListener("submit", function (event) {
    const form = event.target;
    if (!form.matches(".product-purchase-form")) return;
    const picker = document.querySelector("[data-variant-picker]");
    if (!picker) return;
    const selected = picker.querySelector("[data-variant-radio]:checked");
    const hidden = form.querySelector("[data-selected-variant]");
    if (!selected || !hidden || !hidden.value) {
        event.preventDefault();
        const firstOption = picker.querySelector("[data-variant-radio]");
        if (firstOption) firstOption.focus();
        picker.scrollIntoView({behavior: "smooth", block: "center"});
        picker.setAttribute("aria-label", "برای افزودن به سبد خرید، ابتدا رنگ و مدل را انتخاب کنید");
    }
});
</script>
@endsection

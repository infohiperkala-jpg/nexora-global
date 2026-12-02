@extends('storefront.layout')

@section('title', 'فهرست محصولات — NEXORA GLOBAL')

@push('styles')
<style>
.catalog-intro{padding:30px 0 20px}.catalog-intro h1{font-size:clamp(28px,4vw,40px);margin:0 0 8px}.catalog-intro p{margin:0}
.catalog-shell{display:grid;grid-template-columns:260px minmax(0,1fr);gap:22px;align-items:start;padding-bottom:35px}
.filter-panel,.results-panel{background:#fff;border:1px solid #e3e8ef;border-radius:14px;padding:18px;min-width:0}
.filter-panel{position:sticky;top:16px}.filter-panel h2{font-size:18px;margin:0 0 14px}.field{display:grid;gap:6px;margin-bottom:13px}.field label{font-size:13px;font-weight:650;color:#344054}
.field input,.field select{width:100%;min-width:0;padding:10px 11px;border:1px solid #cbd5e1;border-radius:8px;font:inherit;background:#fff;color:#172334}
.field small,.hint{font-size:12px;color:#758195}.field-error{font-size:12px;color:#b42318}.filter-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.filter-actions .button{border:0;cursor:pointer;font:inherit}.clear-link{font-size:13px;color:#53657a}
.results-top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px}.results-top h2{font-size:20px;margin:0}.sort-select{padding:9px 10px;border:1px solid #cbd5e1;border-radius:8px;background:#fff}
.product-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(205px,1fr));gap:15px}.product-card{border:1px solid #e6ebf1;border-radius:12px;overflow:hidden;min-width:0;transition:box-shadow .15s,transform .15s}.product-card:hover{box-shadow:0 8px 24px rgba(16,35,60,.09);transform:translateY(-2px)}
.product-card a{display:block;color:inherit;text-decoration:none}.product-image,.product-placeholder{width:100%;height:190px;object-fit:cover;background:#edf1f6;display:block}.product-placeholder{display:grid;place-items:center;color:#718096}.product-info{padding:13px}.product-name{font-weight:700;line-height:1.4;min-height:44px}.product-meta{font-size:12px;color:#718096;margin-top:6px}.product-price{font-size:16px;font-weight:750;margin-top:9px;overflow-wrap:anywhere}.empty-state{padding:38px 18px;text-align:center;border:1px dashed #cbd5e1;border-radius:12px;color:#667085}.pagination{margin-top:22px;overflow-x:auto}.pagination nav{display:flex;justify-content:center}
@media(max-width:850px){.catalog-shell{grid-template-columns:1fr}.filter-panel{position:static}.filter-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 12px}}
@media(max-width:520px){.container{padding-left:14px;padding-right:14px}.filter-grid{grid-template-columns:1fr}.product-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.product-image,.product-placeholder{height:145px}.product-info{padding:10px}.product-name{font-size:13px;min-height:0}.product-price{font-size:14px}}
</style>
@endpush

@section('content')
<main class="container">
    <section class="catalog-intro">
        <h1>فهرست محصولات</h1>
        <p class="muted">محصولات تأییدشده را جستجو کنید و با ویژگی‌های دسته‌بندی و قیمت‌های مبتنی بر ارز، نتایج را محدود کنید.</p>
    </section>

    <div class="catalog-shell">
        <aside class="filter-panel">
            <h2>جستجو و فیلترها</h2>
            <form method="get" action="{{ route('catalog.index') }}">
                <div class="filter-grid">
                    <div class="field">
                        <label for="catalog-q">جستجو</label>
                        <input id="catalog-q" name="q" type="search" maxlength="120" value="{{ $filters['q'] ?? '' }}" placeholder="نام محصول، شناسه کالا یا توضیحات">
                    </div>
                    <div class="field">
                        <label for="catalog-category">دسته‌بندی</label>
                        <select id="catalog-category" name="category">
                            <option value="">همه دسته‌بندی‌ها</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" @selected(($filters['category'] ?? '') == $category->id)>{{ $category->parent ? '— ' : '' }}{{ $category->localized_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="catalog-currency">ارز</label>
                        <select id="catalog-currency" name="currency">
                            <option value="">همه ارزها</option>
                            @foreach($currencies as $currency)
                                <option value="{{ $currency->code }}" @selected(strtoupper($filters['currency'] ?? '') === $currency->code)>{{ $currency->code }} — {{ $currency->name }}</option>
                            @endforeach
                        </select>
                        @error('currency')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="field">
                        <label for="catalog-min">حداقل قیمت</label>
                        <input id="catalog-min" name="min_price" type="number" min="0" step="0.01" value="{{ $filters['min_price'] ?? '' }}" placeholder="0.00">
                    </div>
                    <div class="field">
                        <label for="catalog-max">حداکثر قیمت</label>
                        <input id="catalog-max" name="max_price" type="number" min="0" step="0.01" value="{{ $filters['max_price'] ?? '' }}" placeholder="بدون محدودیت">
                    </div>
                    @if($filterDefinitions->isخیرtEmpty())
                        @foreach($filterDefinitions as $field)
                            <div class="field">
                                <label for="filter-{{ $field->code }}">{{ $field->label }}</label>
                                @if($field->field_type === 'multiselect')
                                    @php($selectedOptions = (array) data_get($filters, 'attributes.'.$field->code, []))
                                    <select id="filter-{{ $field->code }}" name="attributes[{{ $field->code }}][]" multiple size="4" aria-describedby="hint-{{ $field->code }}">
                                        @foreach($field->options ?? [] as $option)
                                            <option value="{{ $option }}" @selected(in_array($option, $selectedOptions, true))>{{ $option }}</option>
                                        @endforeach
                                    </select>
                                    <small id="hint-{{ $field->code }}">می‌توانید بیش از یک گزینه انتخاب کنید.</small>
                                @elseif($field->field_type === 'select')
                                    <select id="filter-{{ $field->code }}" name="attributes[{{ $field->code }}]">
                                        <option value="">بدون محدودیت</option>
                                        @foreach($field->options ?? [] as $option)
                                            <option value="{{ $option }}" @selected(data_get($filters, 'attributes.'.$field->code) === $option)>{{ $option }}</option>
                                        @endforeach
                                    </select>
                                @elseif($field->field_type === 'boolean')
                                    <select id="filter-{{ $field->code }}" name="attributes[{{ $field->code }}]">
                                        <option value="">بدون محدودیت</option>
                                        <option value="1" @selected(data_get($filters, 'attributes.'.$field->code) === '1')>بله</option>
                                        <option value="0" @selected(data_get($filters, 'attributes.'.$field->code) === '0')>خیر</option>
                                    </select>
                                @elseif($field->field_type === 'number')
                                    <input id="filter-{{ $field->code }}" type="number" step="any" name="attributes[{{ $field->code }}]" value="{{ data_get($filters, 'attributes.'.$field->code) }}">
                                @else
                                    <input id="filter-{{ $field->code }}" type="text" maxlength="120" name="attributes[{{ $field->code }}]" value="{{ data_get($filters, 'attributes.'.$field->code) }}">
                                @endif
                            </div>
                        @endforeach
                    @endif
                </div>
                <div class="filter-actions">
                    <button class="button" type="submit">اعمال فیلترها</button>
                    <a class="clear-link" href="{{ route('catalog.index') }}">پاک کردن همه</a>
                </div>
                <p class="hint">Price filters and price sorting require one selected currency. Values in different currencies are never mixed.</p>
            </form>
        </aside>

        <section class="results-panel">
            <div class="results-top">
                <div><h2>محصولات موجود</h2><span class="hint">{{ number_format($resultCount) }} نتیجه</span></div>
                <form method="get" action="{{ route('catalog.index') }}">
                    @foreach($filters as $key => $value)
                        @if(is_array($value))
                            @foreach($value as $nestedKey => $nestedValue)
                                @if(is_array($nestedValue))
                                    @foreach($nestedValue as $selectedValue)
                                        <input type="hidden" name="{{ $key }}[{{ $nestedKey }}][]" value="{{ $selectedValue }}">
                                    @endforeach
                                @else
                                    <input type="hidden" name="{{ $key }}[{{ $nestedKey }}]" value="{{ $nestedValue }}">
                                @endif
                            @endforeach
                        @elseif($value !== null && $value !== '')
                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                        @endif
                    @endforeach
                    <label class="hint" for="catalog-sort">مرتب‌سازی بر اساس</label>
                    <select class="sort-select" id="catalog-sort" name="sort" onchange="this.form.submit()">
                        <option value="newest" @selected(($filters['sort'] ?? 'newest') === 'newest')>جدیدترین</option>
                        <option value="oldest" @selected(($filters['sort'] ?? '') === 'oldest')>قدیمی‌ترین</option>
                        <option value="price_low" @selected(($filters['sort'] ?? '') === 'price_low')>قیمت: از کم به زیاد</option>
                        <option value="price_high" @selected(($filters['sort'] ?? '') === 'price_high')>قیمت: از زیاد به کم</option>
                    </select>
                </form>
            </div>

            @if($products->isEmpty())
                <div class="empty-state"><h3>محصولی مطابق جستجو یافت نشد</h3><p>عبارت جستجوی دیگری وارد کنید یا یک یا چند فیلتر را حذف کنید.</p><a class="button" href="{{ route('catalog.index') }}">نمایش همه محصولات</a></div>
            @else
                <div class="product-grid">
                    @foreach($products as $product)
                        <article class="product-card">
                            <a href="{{ route('catalog.show', $product) }}">
                                @if($product->images->first())
                                    <img class="product-image" src="{{ asset($product->images->first()->path) }}" alt="{{ $product->images->first()->alt_text ?? $product->localized_name }}" loading="lazy">
                                @else
                                    <div class="product-placeholder">تصویر به‌زودی اضافه می‌شود</div>
                                @endif
                                <div class="product-info">
                                    <div class="product-name">{{ $product->localized_name }}</div>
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
                <div class="pagination">{{ $products->links() }}</div>
            @endif
        </section>
    </div>
</main>
@endsection

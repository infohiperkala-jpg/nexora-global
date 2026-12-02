@extends('storefront.layout')

@section('title', 'فهرست محصولات — NEXORA GLOBAL')

@push('styles')
<style>
.catalog-intro{padding:clamp(34px,5vw,68px) 0 28px}.catalog-intro h1{font-size:clamp(34px,5vw,58px);letter-spacing:-.05em;line-height:1.05;margin:0 0 12px}.catalog-intro p{margin:0}
.catalog-shell{display:grid;grid-template-columns:270px minmax(0,1fr);gap:24px;align-items:start;padding-bottom:35px}
.filter-panel,.results-panel{background:var(--nx-surface);color:var(--nx-ink);border:1px solid var(--nx-line);border-radius:var(--nx-radius);padding:clamp(16px,2vw,24px);min-width:0;box-shadow:var(--nx-shadow)}
.filter-panel{position:sticky;top:92px}.filter-panel h2{font-size:18px;margin:0 0 14px}.field{display:grid;gap:6px;margin-bottom:13px}.field label{font-size:13px;font-weight:650;color:var(--nx-ink)}
.field input,.field select{width:100%;min-width:0;padding:11px 12px;border:1px solid var(--nx-line);border-radius:10px;font:inherit;background:var(--nx-surface-2);color:var(--nx-ink)}
.field small,.hint{font-size:12px;color:var(--nx-muted)}.field-error{font-size:12px;color:#d65a5a}.filter-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.filter-actions .button{border:0;cursor:pointer;font:inherit}.clear-link{font-size:13px;color:var(--nx-muted)}
.results-top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px}.results-top h2{font-size:20px;margin:0}.sort-select{padding:10px 12px;border:1px solid var(--nx-line);border-radius:10px;background:var(--nx-surface-2);color:var(--nx-ink)}
.product-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:18px}.product-card{background:var(--nx-surface);color:var(--nx-ink);border:1px solid var(--nx-line);border-radius:var(--nx-radius);overflow:hidden;min-width:0;transition:box-shadow .2s,transform .2s}.product-card:hover{box-shadow:var(--nx-shadow);transform:translateY(-3px)}
.product-card a{display:block;color:inherit;text-decoration:none}.product-image,.product-placeholder{width:100%;height:210px;object-fit:cover;background:var(--nx-surface-2);display:block}.product-placeholder{display:grid;place-items:center;color:var(--nx-muted)}.product-info{padding:13px}.product-name{font-weight:700;line-height:1.4;min-height:44px}.product-meta{font-size:12px;color:var(--nx-muted);margin-top:6px}.product-price{font-size:16px;font-weight:750;margin-top:9px;overflow-wrap:anywhere}.empty-state{padding:38px 18px;text-align:center;border:1px dashed var(--nx-line);border-radius:var(--nx-radius);color:var(--nx-muted);background:var(--nx-surface)}.pagination{margin-top:22px;overflow-x:auto}.pagination nav{display:flex;justify-content:center}
@media(max-width:850px){.catalog-shell{grid-template-columns:1fr}.filter-panel{position:static}.filter-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 12px}}
@media(max-width:520px){.container{padding-left:14px;padding-right:14px}.filter-grid{grid-template-columns:1fr}.product-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.product-image,.product-placeholder{height:145px}.product-info{padding:10px}.product-name{font-size:13px;min-height:0}.product-price{font-size:14px}}

.results-panel{min-height:420px}.product-info{padding:15px}.product-name{letter-spacing:-.015em}.field{gap:7px;margin-bottom:16px}.filter-panel h2{font-size:17px;letter-spacing:-.02em}.results-top{padding-bottom:14px;border-bottom:1px solid var(--nx-line)}.catalog-intro p{max-width:760px;line-height:1.9;color:var(--nx-muted)}
@media(max-width:850px){.catalog-shell{gap:14px}.filter-panel{top:auto}}
@media(max-width:520px){.catalog-intro{padding-top:28px}.product-grid{gap:10px}.product-image,.product-placeholder{height:150px}}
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
                    @if($filterDefinitions->isNotEmpty())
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
                                    @if($product->prices->isNotEmpty())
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

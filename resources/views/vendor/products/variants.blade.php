<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(), 0, 2), ['fa','ar','he','ur'], true) ? 'rtl' : 'ltr' }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>گونه‌های محصول — NEXORA GLOBAL</title><link rel="stylesheet" href="{{ asset('css/vendor/product-variants.css') }}"><link rel="stylesheet" href="{{ asset('css/nexora-theme.css') }}"><link rel="stylesheet" href="{{ asset('css/nexora-admin.css') }}"></head>
<body><header class="vendor-header"><strong>NEXORA GLOBAL / {{ __('مرکز فروشنده') }}</strong><nav class="vendor-nav" aria-label="{{ __('ابزارهای فروشنده') }}"><a href="{{ route('vendor.products.index') }}">{{ __('محصولات') }}</a><a href="{{ route('vendor.fulfillments.index') }}">{{ __('مرسوله‌ها') }}</a><a href="{{ route('vendor.warehouses.index') }}">{{ __('انبارها') }}</a><a href="{{ route('vendor.purchasing.index') }}">{{ __('خرید و تأمین') }}</a><a href="{{ route('vendor.warehouses.cycle-counts.index') }}">{{ __('شمارش موجودی') }}</a><a href="{{ route('vendor.finance.index') }}">{{ __('امور مالی') }}</a></nav><button type="button" class="nx-theme-toggle" data-theme-toggle>{{ __('تغییر پوسته') }}</button></header><main>
<a href="{{ route('vendor.products.index') }}">محصولات ←</a><h1>گونه‌های محصول: {{ $product->name }}</h1>
<p class="muted">هر گونه محصول، شناسه کالا، ویژگی‌ها، موجودی و تعدیل قیمت مستقل دارد. پس از تعریف گونه‌ها، موجودی محصول از مجموع موجودی گونه‌های آن محاسبه می‌شود.</p>
@if(session('status'))<p role="status" class="notice">{{ session('status') }}</p>@endif
@if($errors->any())<div class="error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="panel"><h2>افزودن گونه</h2><form method="post" enctype="multipart/form-data" action="{{ route('vendor.products.variants.store',$product) }}">@csrf
<div class="grid"><label>شناسه کالای گونه<input name="sku" maxlength="100" required value="{{ old('sku') }}"></label><label>نام گونه<input name="name" maxlength="190" placeholder="مشکی / بزرگ" required value="{{ old('name') }}"></label><label>موجودی اولیه<input type="number" min="0" name="stock_quantity" required value="{{ old('stock_quantity',0) }}"></label><label>تصویر این رنگ / مدل<input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/avif"></label><label>تعدیل قیمت (بر حسب واحد پول محصول)<input type="number" step="0.000001" name="price_adjustment" value="{{ old('price_adjustment',0) }}"></label></div>
<h3>ویژگی‌ها</h3><div class="grid"><label>رنگ<input name="options[color]" maxlength="100" placeholder="مشکی"></label><label>اندازه<input name="options[size]" maxlength="100" placeholder="بزرگ"></label><label>مدل<input name="options[model]" maxlength="100" placeholder="2026"></label></div>
<div class="variant-extra-options" data-option-editor><strong>ویژگی‌های دلخواه</strong><div data-option-rows data-next-index="0"></div><button type="button" class="button-secondary" data-add-option>افزودن ویژگی دلخواه +</button><small class="muted">برای نمونه: حافظه، ظرفیت باتری یا نوع اتصال.</small></div>
<button type="submit">ایجاد گونه</button></form></section>
<section class="panel"><h2>گونه‌های موجود</h2><p>موجودی تجمیعی محصول: <strong>{{ $product->stock_quantity }}</strong></p>
@if($product->variants->isEmpty())<p>هنوز گونه‌ای ثبت نشده است.</p>@else
<div class="table-wrap"><table><thead><tr><th>شناسه کالا</th><th>نام / ویژگی‌ها</th><th>موجودی گونه</th><th>موجودی انبارها</th><th>گردش موجودی</th><th>تعدیل قیمت</th><th>وضعیت</th><th>به‌روزرسانی</th></tr></thead><tbody>
@foreach($product->variants as $variant)<tr><td>{{ $variant->sku }}</td><td><strong>{{ $variant->name }}</strong><small>{{ collect($variant->options)->map(fn($v,$k)=>(['color'=>'رنگ','size'=>'اندازه','model'=>'مدل'][$k] ?? $k).': '.$v)->implode(' · ') }}</small></td><td><strong>{{ number_format($variant->stock_quantity) }}</strong><small>موجودی تجمیعی این گونه</small></td>
<td>
@if($variant->warehouseStocks->isEmpty())<small class="muted">موجودی انباری برای این گونه ثبت نشده است.</small>
@else
@foreach($variant->warehouseStocks as $warehouseStock)
<div class="variant-warehouse-balance"><strong>{{ $warehouseStock->warehouse?->name ?? 'انبار نامشخص' }}</strong><small>موجود: {{ number_format($warehouseStock->quantity) }} · رزروشده: {{ number_format($warehouseStock->reserved_quantity) }} · قابل تخصیص: {{ number_format(max(0,$warehouseStock->quantity - $warehouseStock->reserved_quantity)) }}</small></div>
@endforeach
@endif
</td>
<td>
@forelse($variant->inventoryMovements->take(3) as $movement)
<div class="variant-movement"><strong>{{ $movement->quantity_change > 0 ? '+' : '' }}{{ $movement->quantity_change }}</strong><small>{{ $movement->movement_type }} · {{ $movement->created_at?->format('Y-m-d H:i') }}</small>@if($movement->note)<small>{{ $movement->note }}</small>@endif</div>
@empty<small class="muted">گردش ثبت‌شده‌ای وجود ندارد.</small>@endforelse
</td>
<td>{{ $variant->price_adjustment }}</td><td>{{ $variant->is_active ? 'فعال' : 'غیرفعال' }}</td><td><form method="post" enctype="multipart/form-data" action="{{ route('vendor.products.variants.update',[$product,$variant]) }}">@csrf @method('put')
<input name="sku" value="{{ $variant->sku }}" required><input name="name" value="{{ $variant->name }}" required>@if($variant->image_path)<img src="{{ asset('storage/'.$variant->image_path) }}" alt="تصویر {{ $variant->name }}" width="64" height="64" loading="lazy">@endif<label>جایگزینی تصویر<input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/avif"></label>
<div class="grid">
<label>رنگ<input name="options[color]" value="{{ $variant->options['color'] ?? '' }}" maxlength="100"></label>
<label>اندازه<input name="options[size]" value="{{ $variant->options['size'] ?? '' }}" maxlength="100"></label>
<label>مدل<input name="options[model]" value="{{ $variant->options['model'] ?? '' }}" maxlength="100"></label>
</div>
<div class="variant-extra-options" data-option-editor><strong>ویژگی‌های دلخواه</strong><div data-option-rows data-next-index="{{ collect($variant->options)->keys()->reject(fn ($key) => in_array($key, ['color','size','model'], true))->count() }}">
@php($extraIndex = 0)
@foreach($variant->options as $key => $value)
@if(!in_array($key, ['color','size','model'], true))
<div class="variant-extra-option"><input name="extra_options[{{ $extraIndex }}][key]" value="{{ $key }}" maxlength="50" placeholder="نام ویژگی"><input name="extra_options[{{ $extraIndex }}][value]" value="{{ $value }}" maxlength="100" placeholder="مقدار"><button type="button" class="button-secondary" data-remove-option>حذف</button></div>
@php($extraIndex++)
@endif
@endforeach
</div><button type="button" class="button-secondary" data-add-option>افزودن ویژگی دلخواه +</button></div>
<label>موجودی<input type="number" min="0" name="stock_quantity" value="{{ $variant->stock_quantity }}" required></label><label>دلیل تغییر موجودی<input name="stock_note" maxlength="255" placeholder="در صورت تغییر موجودی الزامی است"></label><input type="number" step="0.000001" name="price_adjustment" value="{{ $variant->price_adjustment }}"><select name="is_active"><option value="1" @selected($variant->is_active)>فعال</option><option value="0" @selected(!$variant->is_active)>غیرفعال</option></select><button>ذخیره</button></form></td></tr>@endforeach
</tbody></table></div>@endif</section></main><script>
document.addEventListener('click', function (event) {
    const add = event.target.closest('[data-add-option]');
    if (add) {
        const editor = add.closest('[data-option-editor]');
        const rows = editor.querySelector('[data-option-rows]');
        const index = Number(rows.dataset.nextIndex || 0);
        rows.dataset.nextIndex = String(index + 1);
        const row = document.createElement('div');
        row.className = 'variant-extra-option';
        row.innerHTML = '<input maxlength="50" placeholder="نام ویژگی" aria-label="نام ویژگی"><input maxlength="100" placeholder="مقدار" aria-label="مقدار"><button type="button" class="button-secondary" data-remove-option>حذف</button>';
        row.children[0].name = 'extra_options[' + index + '][key]';
        row.children[1].name = 'extra_options[' + index + '][value]';
        rows.appendChild(row);
    }
    const remove = event.target.closest('[data-remove-option]');
    if (remove) remove.closest('.variant-extra-option').remove();
});
</script><script src="{{ asset('js/nexora-theme.js') }}" defer></script></body></html>

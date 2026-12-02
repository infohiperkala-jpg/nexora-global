<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(), 0, 2), ['fa','ar','he','ur'], true) ? 'rtl' : 'ltr' }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>گونه‌های محصول — NEXORA GLOBAL</title><link rel="stylesheet" href="{{ asset('css/vendor/product-variants.css') }}"></head>
<body><header><strong>NEXORA GLOBAL / مرکز فروشنده</strong></header><main>
<a href="{{ route('vendor.products.index') }}">محصولات ←</a><h1>گونه‌های محصول: {{ $product->name }}</h1>
<p class="muted">هر گونه محصول، شناسه کالا، ویژگی‌ها، موجودی و تعدیل قیمت مستقل دارد. پس از تعریف گونه‌ها، موجودی محصول از مجموع موجودی گونه‌های آن محاسبه می‌شود.</p>
@if(session('status'))<p role="status" class="notice">{{ session('status') }}</p>@endif
@if($errors->any())<div class="error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="panel"><h2>افزودن گونه</h2><form method="post" action="{{ route('vendor.products.variants.store',$product) }}">@csrf
<div class="grid"><label>شناسه کالای گونه<input name="sku" maxlength="100" required value="{{ old('sku') }}"></label><label>نام گونه<input name="name" maxlength="190" placeholder="مشکی / بزرگ" required value="{{ old('name') }}"></label><label>موجودی اولیه<input type="number" min="0" name="stock_quantity" required value="{{ old('stock_quantity',0) }}"></label><label>تعدیل قیمت (بر حسب واحد پول محصول)<input type="number" step="0.000001" name="price_adjustment" value="{{ old('price_adjustment',0) }}"></label></div>
<h3>ویژگی‌ها</h3><div class="grid"><label>رنگ<input name="options[color]" maxlength="100" placeholder="مشکی"></label><label>اندازه<input name="options[size]" maxlength="100" placeholder="بزرگ"></label><label>مدل<input name="options[model]" maxlength="100" placeholder="2026"></label></div>
<button type="submit">ایجاد گونه</button></form></section>
<section class="panel"><h2>گونه‌های موجود</h2><p>موجودی تجمیعی محصول: <strong>{{ $product->stock_quantity }}</strong></p>
@if($product->variants->isEmpty())<p>هنوز گونه‌ای ثبت نشده است.</p>@else
<div class="table-wrap"><table><thead><tr><th>شناسه کالا</th><th>نام / ویژگی‌ها</th><th>موجودی</th><th>تعدیل قیمت</th><th>وضعیت</th><th>به‌روزرسانی</th></tr></thead><tbody>
@foreach($product->variants as $variant)<tr><td>{{ $variant->sku }}</td><td><strong>{{ $variant->name }}</strong><small>{{ collect($variant->options)->map(fn($v,$k)=>(['color'=>'رنگ','size'=>'اندازه','model'=>'مدل'][$k] ?? $k).': '.$v)->implode(' · ') }}</small></td><td>{{ $variant->stock_quantity }}</td><td>{{ $variant->price_adjustment }}</td><td>{{ $variant->is_active ? 'فعال' : 'غیرفعال' }}</td><td><form method="post" action="{{ route('vendor.products.variants.update',[$product,$variant]) }}">@csrf @method('put')
<input name="sku" value="{{ $variant->sku }}" required><input name="name" value="{{ $variant->name }}" required>
@foreach($variant->options as $key=>$value)<input name="options[{{ $key }}]" value="{{ $value }}" aria-label="{{ $key }}">@endforeach
<label>موجودی<input type="number" min="0" name="stock_quantity" value="{{ $variant->stock_quantity }}" required></label><label>دلیل تغییر موجودی<input name="stock_note" maxlength="255" placeholder="در صورت تغییر موجودی الزامی است"></label><input type="number" step="0.000001" name="price_adjustment" value="{{ $variant->price_adjustment }}"><select name="is_active"><option value="1" @selected($variant->is_active)>فعال</option><option value="0" @selected(!$variant->is_active)>غیرفعال</option></select><button>ذخیره</button></form></td></tr>@endforeach
</tbody></table></div>@endif</section></main></body></html>

<!doctype html>
<html lang="{{ str_replace("_", "-", app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(), 0, 2), ["fa", "ar", "he", "ur"], true) ? "rtl" : "ltr" }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $mode === 'create' ? 'افزودن محصول' : 'ویرایش محصول' }} — NEXORA GLOBAL</title>
<style>
body{font-family:system-ui,sans-serif;background:#f4f6f9;color:#182230;margin:0}header{background:#152238;color:white;padding:18px 5%}main{max-width:900px;margin:26px auto;padding:0 18px}.panel{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:20px;margin:14px 0}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}label{display:block;font-weight:600;margin:12px 0 6px}input,select,textarea{width:100%;box-sizing:border-box;padding:10px;border:1px solid #cbd5e1;border-radius:7px;font:inherit}textarea{min-height:110px}.btn{background:#1d5eaa;color:#fff;border:0;padding:11px 16px;border-radius:7px;cursor:pointer}.muted{color:#667085}.error{color:#a22}.price-row{display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:8px;margin:10px 0;align-items:end}.price-row button{padding:10px}@media(max-width:650px){.price-row{grid-template-columns:1fr 1fr}.price-row button{grid-column:span 2}}
</style><link rel="stylesheet" href="{{ asset('css/nexora-theme.css') }}"><link rel="stylesheet" href="{{ asset('css/nexora-admin.css') }}"></head>
<body><header class="vendor-header"><strong>NEXORA GLOBAL / {{ __('مرکز فروشنده') }}</strong><nav class="vendor-nav" aria-label="{{ __('ابزارهای فروشنده') }}"><a href="{{ route('vendor.products.index') }}">{{ __('محصولات') }}</a><a href="{{ route('vendor.fulfillments.index') }}">{{ __('مرسوله‌ها') }}</a><a href="{{ route('vendor.warehouses.index') }}">{{ __('انبارها') }}</a><a href="{{ route('vendor.purchasing.index') }}">{{ __('خرید و تأمین') }}</a><a href="{{ route('vendor.warehouses.cycle-counts.index') }}">{{ __('شمارش موجودی') }}</a><a href="{{ route('vendor.finance.index') }}">{{ __('امور مالی') }}</a></nav><button type="button" class="nx-theme-toggle" data-theme-toggle>{{ __('تغییر پوسته') }}</button></header>
<main><h1>{{ $mode === 'create' ? 'افزودن محصول' : 'ویرایش محصول' }}</h1>
<p class="muted">محصولات جدید و ویرایش‌شده پیش از نمایش در فروشگاه عمومی بررسی می‌شوند.</p>
@if($errors->any())<div class="panel error"><strong>لطفاً موارد زیر را اصلاح کنید:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form method="post" enctype="multipart/form-data" action="{{ $mode === 'create' ? route('vendor.products.store') : route('vendor.products.update',$product) }}">
@csrf @if($mode === 'edit') @method('PUT') @endif
<section class="panel"><h2>جزئیات محصول</h2>
<label for="name">نام محصول *</label><input id="name" name="name" maxlength="190" required value="{{ old('name',$product->name) }}">
<div class="grid">
<div><label for="category_id">دسته‌بندی</label><select id="category_id" name="category_id"><option value="">انتخاب دسته‌بندی</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(old('category_id',$product->category_id)==$category->id) >{{ $category->localized_name }}</option>@endforeach</select></div>
<div><label for="sku">شناسه کالا / کد محصول</label><input id="sku" name="sku" maxlength="100" value="{{ old('sku',$product->sku) }}"></div>
<div><label for="product_type">نوع محصول</label><select id="product_type" name="product_type">@foreach(['physical'=>'فیزیکی','digital'=>'دیجیتال','service'=>'خدمات'] as $value=>$label)<option value="{{ $value }}" @selected(old('product_type',$product->product_type ?: 'physical')===$value)>{{ $label }}</option>@endforeach</select></div>
<div><label for="condition">وضعیت کالا</label><select id="condition" name="condition">@foreach(['new'=>'نو','used'=>'دست‌دوم','refurbished'=>'بازسازی‌شده'] as $value=>$label)<option value="{{ $value }}" @selected(old('condition',$product->condition ?: 'new')===$value)>{{ $label }}</option>@endforeach</select></div>
</div>
<label for="short_description">توضیح کوتاه</label><textarea id="short_description" name="short_description" maxlength="1000">{{ old('short_description',$product->short_description) }}</textarea>
<label for="description">توضیحات کامل</label><textarea id="description" name="description" maxlength="30000">{{ old('description',$product->description) }}</textarea>
</section>
<section class="panel" id="dynamic-attributes"><h2>مشخصات اختصاصی دسته‌بندی</h2>
<p class="muted">این فیلدها توسط مدیر برای هر دسته‌بندی تنظیم شده‌اند. برای نمایش فرم مشخصات، یک دسته‌بندی انتخاب کنید.</p>
@foreach($categories as $category)
<div class="dynamic-attribute-group" data-category-id="{{ $category->id }}" hidden>
<h3>{{ $category->localized_name }}</h3>
@if($category->attributeDefinitions->isEmpty())
<p class="muted">برای این دسته‌بندی مشخصه اضافه‌ای تنظیم نشده است.</p>
@endif
<div class="grid">
@foreach($category->attributeDefinitions->where('is_visible',true) as $field)
@php($attributeValue = old('attributes.'.$field->code, data_get($product->attributes, $field->code)))
<div>
<label>{{ $field->label }} @if($field->is_required)*@endif</label>
@if($field->field_type === 'select')
<select name="attributes[{{ $field->code }}]" @required($field->is_required)>
<option value="">انتخاب کنید...</option>
@foreach($field->options ?? [] as $option)<option value="{{ $option }}" @selected((string)$attributeValue===(string)$option)>{{ $option }}</option>@endforeach
</select>
@elseif($field->field_type === 'multiselect')
<select name="attributes[{{ $field->code }}][]" multiple @required($field->is_required)>
@foreach($field->options ?? [] as $option)<option value="{{ $option }}" @selected(in_array($option, is_array($attributeValue) ? $attributeValue : [], true))>{{ $option }}</option>@endforeach
</select>
@elseif($field->field_type === 'boolean')
<input type="hidden" name="attributes[{{ $field->code }}]" value="0">
<label><input style="width:auto" type="checkbox" name="attributes[{{ $field->code }}]" value="1" @checked((bool)$attributeValue)> بله</label>
@else
<input type="{{ $field->field_type === 'number' ? 'number' : 'text' }}" name="attributes[{{ $field->code }}]" value="{{ $attributeValue }}" @required($field->is_required) @if($field->field_type === 'number') step="any" @endif>
@endif
</div>
@endforeach
</div>
</div>
@endforeach
</section>
<section class="panel"><h2>قیمت‌گذاری — چندارزی</h2><p class="muted">برای هر ارز مبلغ جداگانه وارد کنید. تبدیل ارز در این بخش انجام نمی‌شود و به ماژول نرخ ارز وابسته است.</p>
<div id="prices">
@php($defaultCurrency = $currencies->first()?->code ?? 'USD')
@php($existingPrices = old('prices', $product->exists ? $product->prices->map(fn($p)=>['currency_code'=>$p->currency_code,'amount'=>$p->amount,'compare_at_amount'=>$p->compare_at_amount])->toArray() : [['currency_code'=>$defaultCurrency,'amount'=>'','compare_at_amount'=>'']]))
<datalist id="active-currencies">@foreach($currencies as $currency)<option value="{{ $currency->code }}" label="{{ $currency->name }}">@endforeach</datalist>
@foreach($existingPrices as $i=>$price)
<div class="price-row">
<div><label>ارز (استاندارد ISO)</label><input list="active-currencies" name="prices[{{ $i }}][currency_code]" maxlength="3" pattern="[A-Z]{3}" required value="{{ $price['currency_code'] }}"></div>
<div><label>قیمت *</label><input type="number" step="0.000001" min="0.000001" name="prices[{{ $i }}][amount]" required value="{{ $price['amount'] }}"></div>
<div><label>قیمت مقایسه‌ای</label><input type="number" step="0.000001" min="0.000001" name="prices[{{ $i }}][compare_at_amount]" value="{{ $price['compare_at_amount'] ?? '' }}"></div>
<button type="button" class="btn" onclick="this.parentElement.remove()">حذف</button>
</div>
@endforeach
</div><button type="button" class="btn" id="add-price">+ افزودن ارز</button>
</section>
<section class="panel"><h2>موجودی و ویژگی‌ها</h2>
@if($mode === 'edit')<p><a href="{{ route('vendor.products.variants.index', $product) }}">مدیریت تنوع‌های محصول (رنگ، اندازه، مدل، شناسه کالا و موجودی هر تنوع) ←</a></p>@endif
<div class="grid">
<div><label for="stock_quantity">تعداد موجودی</label><input id="stock_quantity" type="number" min="0" name="stock_quantity" value="{{ old('stock_quantity',$product->stock_quantity ?? 0) }}"></div>
<div><label for="stock_adjustment_note">دلیل تغییر موجودی</label><input id="stock_adjustment_note" name="stock_adjustment_note" maxlength="255" value="{{ old('stock_adjustment_note') }}" placeholder="موجودی اولیه، اصلاح، کالای آسیب‌دیده..."><small class="muted">هنگام تغییر موجودی فعلی الزامی است و در دفتر موجودی ثبت می‌شود.</small></div>
<div><label for="weight_kg">وزن (کیلوگرم)</label><input id="weight_kg" type="number" min="0" step="0.0001" name="weight_kg" value="{{ old('weight_kg',$product->weight_kg) }}"></div>
</div>
<label><input style="width:auto" type="checkbox" name="track_inventory" value="1" @checked(old('track_inventory',$product->track_inventory ?? true))> رهگیری موجودی</label>
<label for="attributes_json">ویژگی‌های تکمیلی (شیء JSON اختیاری)</label>
<textarea id="attributes_json" name="attributes_json" placeholder='{"color":"Black","material":"Aluminium","warranty_months":12}'>{{ old('attributes_json', '') }}</textarea>
<p class="muted">فیلدهای اختصاصی دسته‌بندی بر اساس تعاریف مدیر اعتبارسنجی می‌شوند. این بخش JSON برای مشخصات تکمیلی کلید/مقدار است.</p>
<label for="images">تصاویر محصول (JPG، PNG، WebP؛ حداکثر ۸ فایل، هرکدام ۴ مگابایت)</label><input id="images" type="file" name="images[]" accept=".jpg,.jpeg,.png,.webp" multiple>
@if($product->exists && $product->images->isNotEmpty())<p class="muted">تصاویر قبلی حفظ می‌شوند و تصاویر بارگذاری‌شده جدید به آن‌ها افزوده می‌شوند.</p>@endif
</section>
<button class="btn" type="submit">{{ $mode === 'create' ? 'ارسال محصول برای بررسی' : 'ذخیره و ارسال مجدد برای بررسی' }}</button>
<a href="{{ route('vendor.products.index') }}">انصراف</a>
</form></main>
<script>
(function(){
 const categorySelect=document.getElementById('category_id');
 const groups=document.querySelectorAll('.dynamic-attribute-group');
 function syncAttributeGroups(){
  groups.forEach(group=>{
   const active=group.dataset.categoryId===categorySelect.value;
   group.hidden=!active;
   group.querySelectorAll('input,select,textarea').forEach(field=>{field.disabled=!active;});
  });
 }
 categorySelect.addEventListener('change',syncAttributeGroups);
 syncAttributeGroups();
 let nextIndex=document.querySelectorAll('#prices .price-row').length;
 document.getElementById('add-price').addEventListener('click',function(){
  if(document.querySelectorAll('#prices .price-row').length>=10){alert('حداکثر ۱۰ ارز برای هر محصول مجاز است.');return;}
  const row=document.createElement('div');row.className='price-row';
  row.innerHTML='<div><label>ارز (استاندارد ISO)</label><input list="active-currencies" name="prices['+nextIndex+'][currency_code]" maxlength="3" pattern="[A-Z]{3}" required placeholder="EUR"></div><div><label>قیمت *</label><input type="number" step="0.000001" min="0.000001" name="prices['+nextIndex+'][amount]" required></div><div><label>قیمت مقایسه‌ای</label><input type="number" step="0.000001" min="0.000001" name="prices['+nextIndex+'][compare_at_amount]"></div><button type="button" class="btn">حذف</button>';
  row.querySelector('button').addEventListener('click',()=>row.remove());
  document.getElementById('prices').appendChild(row);nextIndex++;
 });
})();
</script><script src="{{ asset('js/nexora-theme.js') }}" defer></script></body></html>

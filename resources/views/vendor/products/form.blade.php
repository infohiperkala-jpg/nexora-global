<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $mode === 'create' ? 'Add product' : 'Edit product' }} — NEXORA GLOBAL</title>
<style>
body{font-family:system-ui,sans-serif;background:#f4f6f9;color:#182230;margin:0}header{background:#152238;color:white;padding:18px 5%}main{max-width:900px;margin:26px auto;padding:0 18px}.panel{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:20px;margin:14px 0}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}label{display:block;font-weight:600;margin:12px 0 6px}input,select,textarea{width:100%;box-sizing:border-box;padding:10px;border:1px solid #cbd5e1;border-radius:7px;font:inherit}textarea{min-height:110px}.btn{background:#1d5eaa;color:#fff;border:0;padding:11px 16px;border-radius:7px;cursor:pointer}.muted{color:#667085}.error{color:#a22}.price-row{display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:8px;margin:10px 0;align-items:end}.price-row button{padding:10px}@media(max-width:650px){.price-row{grid-template-columns:1fr 1fr}.price-row button{grid-column:span 2}}
</style></head>
<body><header><strong>NEXORA GLOBAL / Seller Center</strong></header>
<main><h1>{{ $mode === 'create' ? 'Add a product' : 'Edit product' }}</h1>
<p class="muted">New and changed products enter review before appearing in the public catalog.</p>
@if($errors->any())<div class="panel error"><strong>Please correct the following:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form method="post" enctype="multipart/form-data" action="{{ $mode === 'create' ? route('vendor.products.store') : route('vendor.products.update',$product) }}">
@csrf @if($mode === 'edit') @method('PUT') @endif
<section class="panel"><h2>Product details</h2>
<label for="name">Product name *</label><input id="name" name="name" maxlength="190" required value="{{ old('name',$product->name) }}">
<div class="grid">
<div><label for="category_id">Category</label><select id="category_id" name="category_id"><option value="">Select category</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(old('category_id',$product->category_id)==$category->id) >{{ $category->localized_name }}</option>@endforeach</select></div>
<div><label for="sku">SKU / product code</label><input id="sku" name="sku" maxlength="100" value="{{ old('sku',$product->sku) }}"></div>
<div><label for="product_type">Product type</label><select id="product_type" name="product_type">@foreach(['physical'=>'Physical','digital'=>'Digital','service'=>'Service'] as $value=>$label)<option value="{{ $value }}" @selected(old('product_type',$product->product_type ?: 'physical')===$value)>{{ $label }}</option>@endforeach</select></div>
<div><label for="condition">Condition</label><select id="condition" name="condition">@foreach(['new'=>'New','used'=>'Used','refurbished'=>'Refurbished'] as $value=>$label)<option value="{{ $value }}" @selected(old('condition',$product->condition ?: 'new')===$value)>{{ $label }}</option>@endforeach</select></div>
</div>
<label for="short_description">Short description</label><textarea id="short_description" name="short_description" maxlength="1000">{{ old('short_description',$product->short_description) }}</textarea>
<label for="description">Full description</label><textarea id="description" name="description" maxlength="30000">{{ old('description',$product->description) }}</textarea>
</section>
<section class="panel" id="dynamic-attributes"><h2>Category-specific specifications</h2>
<p class="muted">These fields are configured by the administrator for each category. Select a category to load its own specification form.</p>
@foreach($categories as $category)
<div class="dynamic-attribute-group" data-category-id="{{ $category->id }}" hidden>
<h3>{{ $category->localized_name }}</h3>
@if($category->attributeDefinitions->isEmpty())
<p class="muted">No extra specifications are configured for this category.</p>
@endif
<div class="grid">
@foreach($category->attributeDefinitions->where('is_visible',true) as $field)
@php($attributeValue = old('attributes.'.$field->code, data_get($product->attributes, $field->code)))
<div>
<label>{{ $field->label }} @if($field->is_required)*@endif</label>
@if($field->field_type === 'select')
<select name="attributes[{{ $field->code }}]" @required($field->is_required)>
<option value="">Choose...</option>
@foreach($field->options ?? [] as $option)<option value="{{ $option }}" @selected((string)$attributeValue===(string)$option)>{{ $option }}</option>@endforeach
</select>
@elseif($field->field_type === 'multiselect')
<select name="attributes[{{ $field->code }}][]" multiple @required($field->is_required)>
@foreach($field->options ?? [] as $option)<option value="{{ $option }}" @selected(in_array($option, is_array($attributeValue) ? $attributeValue : [], true))>{{ $option }}</option>@endforeach
</select>
@elseif($field->field_type === 'boolean')
<input type="hidden" name="attributes[{{ $field->code }}]" value="0">
<label><input style="width:auto" type="checkbox" name="attributes[{{ $field->code }}]" value="1" @checked((bool)$attributeValue)> Yes</label>
@else
<input type="{{ $field->field_type === 'number' ? 'number' : 'text' }}" name="attributes[{{ $field->code }}]" value="{{ $attributeValue }}" @required($field->is_required) @if($field->field_type === 'number') step="any" @endif>
@endif
</div>
@endforeach
</div>
</div>
@endforeach
</section>
<section class="panel"><h2>Pricing — multiple currencies</h2><p class="muted">Enter a separate amount for each currency. Do not convert currencies here; exchange-rate automation will be a separate module.</p>
<div id="prices">
@php($defaultCurrency = $currencies->first()?->code ?? 'USD')
@php($existingPrices = old('prices', $product->exists ? $product->prices->map(fn($p)=>['currency_code'=>$p->currency_code,'amount'=>$p->amount,'compare_at_amount'=>$p->compare_at_amount])->toArray() : [['currency_code'=>$defaultCurrency,'amount'=>'','compare_at_amount'=>'']]))
<datalist id="active-currencies">@foreach($currencies as $currency)<option value="{{ $currency->code }}" label="{{ $currency->name }}">@endforeach</datalist>
@foreach($existingPrices as $i=>$price)
<div class="price-row">
<div><label>Currency (ISO)</label><input list="active-currencies" name="prices[{{ $i }}][currency_code]" maxlength="3" pattern="[A-Z]{3}" required value="{{ $price['currency_code'] }}"></div>
<div><label>Price *</label><input type="number" step="0.000001" min="0.000001" name="prices[{{ $i }}][amount]" required value="{{ $price['amount'] }}"></div>
<div><label>Compare-at price</label><input type="number" step="0.000001" min="0.000001" name="prices[{{ $i }}][compare_at_amount]" value="{{ $price['compare_at_amount'] ?? '' }}"></div>
<button type="button" class="btn" onclick="this.parentElement.remove()">Remove</button>
</div>
@endforeach
</div><button type="button" class="btn" id="add-price">+ Add currency</button>
</section>
<section class="panel"><h2>Inventory and attributes</h2>
@if($mode === 'edit')<p><a href="{{ route('vendor.products.variants.index', $product) }}">Manage product variants (color, size, model, SKU and variant stock) →</a></p>@endif
<div class="grid">
<div><label for="stock_quantity">Stock quantity</label><input id="stock_quantity" type="number" min="0" name="stock_quantity" value="{{ old('stock_quantity',$product->stock_quantity ?? 0) }}"></div>
<div><label for="stock_adjustment_note">Stock change reason</label><input id="stock_adjustment_note" name="stock_adjustment_note" maxlength="255" value="{{ old('stock_adjustment_note') }}" placeholder="Opening count, correction, damaged stock..."><small class="muted">Required when changing existing stock; recorded in the inventory ledger.</small></div>
<div><label for="weight_kg">Weight (kg)</label><input id="weight_kg" type="number" min="0" step="0.0001" name="weight_kg" value="{{ old('weight_kg',$product->weight_kg) }}"></div>
</div>
<label><input style="width:auto" type="checkbox" name="track_inventory" value="1" @checked(old('track_inventory',$product->track_inventory ?? true))> Track inventory</label>
<label for="attributes_json">Additional attributes (optional JSON object)</label>
<textarea id="attributes_json" name="attributes_json" placeholder='{"color":"Black","material":"Aluminium","warranty_months":12}'>{{ old('attributes_json', '') }}</textarea>
<p class="muted">Category-specific fields above are validated against the administrator's field definitions. This JSON box is for additional key/value specifications.</p>
<label for="images">Product images (JPG, PNG, WebP; up to 8 files, 4 MB each)</label><input id="images" type="file" name="images[]" accept=".jpg,.jpeg,.png,.webp" multiple>
@if($product->exists && $product->images->isNotEmpty())<p class="muted">Existing images are retained. Newly uploaded images are added.</p>@endif
</section>
<button class="btn" type="submit">{{ $mode === 'create' ? 'Submit product for review' : 'Save and resubmit for review' }}</button>
<a href="{{ route('vendor.products.index') }}">Cancel</a>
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
  if(document.querySelectorAll('#prices .price-row').length>=10){alert('Maximum 10 currencies per product.');return;}
  const row=document.createElement('div');row.className='price-row';
  row.innerHTML='<div><label>Currency (ISO)</label><input list="active-currencies" name="prices['+nextIndex+'][currency_code]" maxlength="3" pattern="[A-Z]{3}" required placeholder="EUR"></div><div><label>Price *</label><input type="number" step="0.000001" min="0.000001" name="prices['+nextIndex+'][amount]" required></div><div><label>Compare-at price</label><input type="number" step="0.000001" min="0.000001" name="prices['+nextIndex+'][compare_at_amount]"></div><button type="button" class="btn">Remove</button>';
  row.querySelector('button').addEventListener('click',()=>row.remove());
  document.getElementById('prices').appendChild(row);nextIndex++;
 });
})();
</script></body></html>

<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Product variants — NEXORA GLOBAL</title><link rel="stylesheet" href="{{ asset('css/vendor/product-variants.css') }}"></head>
<body><header><strong>NEXORA GLOBAL / Seller Center</strong></header><main>
<a href="{{ route('vendor.products.index') }}">← Products</a><h1>Variants: {{ $product->name }}</h1>
<p class="muted">Each variant has its own SKU, options, stock and price adjustment. Product stock is the aggregate of its variants once variants exist.</p>
@if(session('status'))<p role="status" class="notice">{{ session('status') }}</p>@endif
@if($errors->any())<div class="error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="panel"><h2>Add variant</h2><form method="post" action="{{ route('vendor.products.variants.store',$product) }}">@csrf
<div class="grid"><label>Variant SKU<input name="sku" maxlength="100" required value="{{ old('sku') }}"></label><label>Variant name<input name="name" maxlength="190" placeholder="Black / Large" required value="{{ old('name') }}"></label><label>Opening stock<input type="number" min="0" name="stock_quantity" required value="{{ old('stock_quantity',0) }}"></label><label>Price adjustment (in product currency units)<input type="number" step="0.000001" name="price_adjustment" value="{{ old('price_adjustment',0) }}"></label></div>
<h3>Options</h3><div class="grid"><label>Color<input name="options[color]" maxlength="100" placeholder="Black"></label><label>Size<input name="options[size]" maxlength="100" placeholder="Large"></label><label>Model<input name="options[model]" maxlength="100" placeholder="2026"></label></div>
<button type="submit">Create variant</button></form></section>
<section class="panel"><h2>Existing variants</h2><p>Aggregate product stock: <strong>{{ $product->stock_quantity }}</strong></p>
@if($product->variants->isEmpty())<p>No variants yet.</p>@else
<div class="table-wrap"><table><thead><tr><th>SKU</th><th>Name / options</th><th>Stock</th><th>Price adjustment</th><th>Status</th><th>Update</th></tr></thead><tbody>
@foreach($product->variants as $variant)<tr><td>{{ $variant->sku }}</td><td><strong>{{ $variant->name }}</strong><small>{{ collect($variant->options)->map(fn($v,$k)=>ucfirst($k).': '.$v)->implode(' · ') }}</small></td><td>{{ $variant->stock_quantity }}</td><td>{{ $variant->price_adjustment }}</td><td>{{ $variant->is_active ? 'Active' : 'Inactive' }}</td><td><form method="post" action="{{ route('vendor.products.variants.update',[$product,$variant]) }}">@csrf @method('put')
<input name="sku" value="{{ $variant->sku }}" required><input name="name" value="{{ $variant->name }}" required>
@foreach($variant->options as $key=>$value)<input name="options[{{ $key }}]" value="{{ $value }}" aria-label="{{ $key }}">@endforeach
<label>Stock<input type="number" min="0" name="stock_quantity" value="{{ $variant->stock_quantity }}" required></label><label>Reason for stock change<input name="stock_note" maxlength="255" placeholder="Required if stock changes"></label><input type="number" step="0.000001" name="price_adjustment" value="{{ $variant->price_adjustment }}"><select name="is_active"><option value="1" @selected($variant->is_active)>Active</option><option value="0" @selected(!$variant->is_active)>Inactive</option></select><button>Save</button></form></td></tr>@endforeach
</tbody></table></div>@endif</section></main></body></html>

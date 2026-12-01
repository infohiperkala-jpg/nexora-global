<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>My products — NEXORA GLOBAL</title>
<style>
body{font-family:system-ui,sans-serif;background:#f4f6f9;color:#182230;margin:0}header{background:#152238;color:#fff;padding:18px 5%;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}main{max-width:1100px;margin:28px auto;padding:0 18px}.panel{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:20px;margin:16px 0}.btn{display:inline-block;background:#1d5eaa;color:white;text-decoration:none;padding:10px 14px;border-radius:7px;border:0;cursor:pointer}.muted{color:#667085}table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:12px;border-bottom:1px solid #e8edf2}.status{background:#e8f5ed;padding:12px;border-radius:8px}.pill{padding:4px 8px;background:#eef2f6;border-radius:20px;font-size:12px}@media(max-width:650px){table{font-size:13px}th,td{padding:7px}}
</style></head>
<body>
<header><strong>NEXORA GLOBAL / Seller Center</strong><nav><a style="color:white" href="{{ route('catalog.index') }}">Public catalog</a> · <a style="color:white" href="{{ route('vendor.finance.index') }}">Finance</a> · <a style="color:white" href="{{ route('vendor.fulfillments.index') }}">Shipments</a></nav></header>
<main>
<h1>Product management</h1><p class="muted">Manage your catalog, pricing, stock and product submissions.</p>
@if(session('status'))<p class="status">{{ session('status') }}</p>@endif
<p><a class="btn" href="{{ route('vendor.products.create') }}">+ Add product</a></p>
<section class="panel">
@if($products->isEmpty())
<p class="muted">No products yet. Add your first product to submit it for review.</p>
@else
<div style="overflow-x:auto"><table><thead><tr><th>Product</th><th>SKU</th><th>Prices</th><th>Stock</th><th>Status</th><th>Actions</th></tr></thead><tbody>
@foreach($products as $product)
<tr>
<td><strong>{{ $product->name }}</strong><br><small class="muted">{{ $product->category?->name ?? 'Uncategorized' }}</small></td>
<td>{{ $product->sku ?? '—' }}</td>
<td>@foreach($product->prices as $price)<div>{{ $price->currency_code }} {{ number_format((float)$price->amount,2) }}</div>@endforeach</td>
<td>{{ $product->track_inventory ? $product->stock_quantity : 'Not tracked' }}</td>
<td><span class="pill">{{ str_replace('_',' ',$product->status) }}</span></td>
<td><a href="{{ route('vendor.products.edit',$product) }}">Edit</a>
<form method="post" action="{{ route('vendor.products.destroy',$product) }}" style="display:inline" onsubmit="return confirm('Delete this product?')">@csrf @method('DELETE')<button type="submit" style="border:0;background:none;color:#a22;cursor:pointer">Delete</button></form></td>
</tr>
@endforeach
</tbody></table></div>
<div>{{ $products->links() }}</div>
@endif
</section>
<form method="post" action="{{ route('logout') }}">@csrf<button class="btn" type="submit">Sign out</button></form>
</main></body></html>

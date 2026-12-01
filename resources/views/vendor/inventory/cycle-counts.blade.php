<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Warehouse cycle counts · NEXORA GLOBAL</title><link rel="stylesheet" href="{{ asset('css/vendor/cycle-counts.css') }}"></head>
<body><header><strong>NEXORA GLOBAL / Seller Center</strong><a href="{{ route('vendor.warehouses.index') }}">← Warehouses</a></header><main>
<h1>Warehouse cycle counts</h1><p class="muted">Record physical counts, review variances, then post a controlled adjustment to both warehouse balances and the global product/variant stock projection.</p>
@if(session('status'))<p class="notice">{{ session('status') }}</p>@endif
@if($errors->any())<div class="error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="panel"><h2>Start a count</h2><form method="post" action="{{ route('vendor.warehouses.cycle-counts.store') }}">@csrf<div class="grid">
<label>Warehouse<select name="warehouse_id" required>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}">{{ $warehouse->name }} ({{ $warehouse->code }})</option>@endforeach</select></label>
<label>Reference<input name="reference" maxlength="50" required placeholder="CC-2026-001"></label><label>Note<input name="note" maxlength="2000"></label></div><button @if($warehouses->isEmpty()) disabled @endif>Create count draft</button></form></section>
<section class="panel"><h2>Count records</h2>
@forelse($counts as $count)<article class="count"><div class="count-head"><div><strong>{{ $count->reference }}</strong><small>{{ $count->warehouse->name }} · {{ $count->created_at }}</small></div><span class="status">{{ str_replace('_',' ',$count->status) }}</span></div>
@if($count->status === 'draft')
<form method="post" action="{{ route('vendor.warehouses.cycle-counts.lines.store',$count) }}">@csrf<div class="grid">
<label>Product<select name="product_id" required>@foreach($products as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach</select></label>
<label>Variant ID (if applicable)<input type="number" min="1" name="product_variant_id"></label><label>Physical counted quantity<input type="number" min="0" name="counted_quantity" required></label></div><button @if($products->isEmpty()) disabled @endif>Save physical count</button></form>
@endif
<div class="table-wrap"><table><thead><tr><th>Product</th><th>Expected</th><th>Counted</th><th>Variance</th></tr></thead><tbody>
@forelse($count->lines as $line)<tr><td>{{ $line->product->name }} @if($line->variant) / {{ $line->variant->name }} @endif</td><td>{{ $line->expected_quantity }}</td><td>{{ $line->counted_quantity }}</td><td class="{{ $line->variance < 0 ? 'negative' : ($line->variance > 0 ? 'positive' : '') }}">{{ $line->variance > 0 ? '+' : '' }}{{ $line->variance }}</td></tr>@empty<tr><td colspan="4">No items counted yet.</td></tr>@endforelse
</tbody></table></div>
@if($count->status === 'draft')<form method="post" action="{{ route('vendor.warehouses.cycle-counts.complete',$count) }}" onsubmit="return confirm('Complete this count and post all listed stock variances?')">@csrf<button class="complete" @if($count->lines->isEmpty()) disabled @endif>Review and complete count</button></form>@endif
</article>@empty<p>No cycle counts created yet.</p>@endforelse
</section></main></body></html>

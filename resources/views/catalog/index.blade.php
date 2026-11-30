<!doctype html>
<html lang="{{ str_replace('_','-',app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(),0,2),['fa','ar','he','ur'],true) ? 'rtl' : 'ltr' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>NEXORA GLOBAL — Global Marketplace</title>
<style>
*{box-sizing:border-box}body{font-family:system-ui,sans-serif;margin:0;background:#f6f8fb;color:#182230}header{background:#142238;color:#fff;padding:20px max(5%,calc((100% - 1180px)/2));display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap}header a{color:white}main{max-width:1180px;margin:28px auto;padding:0 18px}.hero{padding:25px 0}.hero h1{font-size:clamp(28px,5vw,44px);margin:0 0 8px}.filters{display:grid;grid-template-columns:2fr 1fr 1fr 1fr 1fr auto;gap:10px;background:white;padding:16px;border:1px solid #e3e8ef;border-radius:12px}input,select{width:100%;padding:10px;border:1px solid #cbd5e1;border-radius:7px}.btn{background:#1d5eaa;color:white;border:0;padding:11px 15px;border-radius:7px;cursor:pointer;text-decoration:none}.products{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:16px;margin:22px 0}.card{background:white;border:1px solid #e3e8ef;border-radius:12px;overflow:hidden}.card img{width:100%;height:190px;object-fit:cover;background:#eef2f6}.placeholder{height:190px;display:grid;place-items:center;background:#eef2f6;color:#667085}.info{padding:14px}.muted{color:#667085;font-size:14px}.price{font-weight:700;font-size:18px;margin-top:8px}.card a{color:inherit;text-decoration:none}.empty{padding:45px;text-align:center;background:white;border-radius:12px}.pagination{margin:24px 0}@media(max-width:850px){.filters{grid-template-columns:repeat(2,1fr)}}@media(max-width:480px){.filters{grid-template-columns:1fr}}
</style></head><body>
<header><strong>NEXORA GLOBAL</strong><nav style="display:flex;align-items:center;gap:14px">@auth @if(auth()->user()->hasRole('super-admin')) <a href="{{ route('admin.dashboard') }}">Admin</a> @elseif(auth()->user()->hasRole('vendor')) <a href="{{ route('vendor.products.index') }}">Seller center</a> @endif @else <a href="{{ route('login') }}">Sign in</a> @endauth
@foreach($headerMenu as $menuItem)<a href="{{ $menuItem->url }}">{{ $menuItem->label }}</a>@endforeach
<form method="post" action="{{ route('locale.switch') }}">@csrf<select name="locale" aria-label="Language" onchange="this.form.submit()">@foreach($locales as $locale)<option value="{{ $locale->code }}" @selected(app()->getLocale()===$locale->code)>{{ $locale->native_name }}</option>@endforeach</select></form></nav></header>
<main><section class="hero">
@if($heroBanner)
@if($heroBanner->image_path)<img src="{{ str_starts_with($heroBanner->image_path,'https://') ? $heroBanner->image_path : asset($heroBanner->image_path) }}" alt="" style="width:100%;max-height:300px;object-fit:cover;border-radius:12px">@endif
<h1>{{ $heroBannerTranslation?->title ?? 'Discover products worldwide' }}</h1>
@if($heroBannerTranslation?->subtitle)<p class="muted">{{ $heroBannerTranslation->subtitle }}</p>@endif
@if($heroBanner->target_url && $heroBannerTranslation?->button_label)<p><a class="btn" href="{{ $heroBanner->target_url }}">{{ $heroBannerTranslation->button_label }}</a></p>@endif
@else
<h1>Discover products worldwide</h1><p class="muted">Explore products from independent stores and international sellers.</p>
@endif
</section>
<form class="filters" method="get" action="{{ route('catalog.index') }}">
<input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search products or SKU">
<select name="category"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(($filters['category'] ?? '')==$category->id)>{{ $category->parent ? "— " : "" }}{{ $category->localized_name }}</option>@endforeach</select>
<select name="currency"><option value="">All currencies</option>@foreach($currencies as $currency)<option value="{{ $currency->code }}" @selected(strtoupper($filters['currency'] ?? '')===$currency->code)>{{ $currency->code }} — {{ $currency->name }}</option>@endforeach</select><span class="muted">@error('currency'){{ $message }}@enderror</span>
@if($filterDefinitions->isNotEmpty())
@foreach($filterDefinitions as $field)
<div class="dynamic-filter">
<label for="filter-{{ $field->code }}">{{ $field->label }}</label>
@if(in_array($field->field_type,['select','multiselect'],true))
<select id="filter-{{ $field->code }}" name="attributes[{{ $field->code }}]">
<option value="">Any</option>
@foreach($field->options ?? [] as $option)<option value="{{ $option }}" @selected(data_get($filters,'attributes.'.$field->code)===$option)>{{ $option }}</option>@endforeach
</select>
@elseif($field->field_type === 'boolean')
<select id="filter-{{ $field->code }}" name="attributes[{{ $field->code }}]">
<option value="">Any</option><option value="1" @selected(data_get($filters,'attributes.'.$field->code)==='1')>Yes</option><option value="0" @selected(data_get($filters,'attributes.'.$field->code)==='0')>No</option>
</select>
@elseif($field->field_type === 'number')
<input id="filter-{{ $field->code }}" type="number" step="any" name="attributes[{{ $field->code }}]" value="{{ data_get($filters,'attributes.'.$field->code) }}" placeholder="{{ $field->label }}">
@else
<input id="filter-{{ $field->code }}" type="text" name="attributes[{{ $field->code }}]" value="{{ data_get($filters,'attributes.'.$field->code) }}" placeholder="{{ $field->label }}">
@endif
</div>
@endforeach
@endif
<input name="min_price" type="number" step="0.01" value="{{ $filters['min_price'] ?? '' }}" placeholder="Min price">
<input name="max_price" type="number" step="0.01" value="{{ $filters['max_price'] ?? '' }}" placeholder="Max price">
<button class="btn" type="submit">Filter</button>
<select name="sort" aria-label="Sort products" onchange="this.form.submit()"><option value="">Newest</option><option value="price_low" @selected(($filters['sort'] ?? '')==='price_low')>Price: low to high</option><option value="price_high" @selected(($filters['sort'] ?? '')==='price_high')>Price: high to low</option><option value="oldest" @selected(($filters['sort'] ?? '')==='oldest')>Oldest</option></select>
</form>
@if($products->isEmpty())<div class="empty"><h2>No products found</h2><p class="muted">Try changing your search or filters. Products appear here after seller submission and approval.</p></div>
@else
<section class="products">
@foreach($products as $product)
<article class="card"><a href="{{ route('catalog.show',$product) }}">
@if($product->images->first())<img src="{{ asset($product->images->first()->path) }}" alt="{{ $product->images->first()->alt_text ?? $product->localized_name }}" loading="lazy">@else<div class="placeholder">No image yet</div>@endif
<div class="info"><strong>{{ $product->localized_name }}</strong><div class="muted">{{ $product->store->name ?? 'Marketplace seller' }} · {{ $product->category?->localized_name ?? 'General' }}</div>
@if($product->prices->isNotEmpty())<div class="price">@foreach($product->prices as $price){{ $price->currency_code }} {{ number_format((float)$price->amount,2) }}@if(!$loop->last)<br>@endif @endforeach</div>@endif
</div></a></article>
@endforeach
</section><div class="pagination">{{ $products->links() }}</div>
@endif
@if($footerPages->isNotEmpty() || $footerMenu->isNotEmpty())
<footer style="border-top:1px solid #e3e8ef;padding:22px 0;margin-top:30px"><strong>Information</strong><nav style="display:flex;gap:14px;flex-wrap:wrap;margin-top:8px">@foreach($footerMenu as $menuItem)<a href="{{ $menuItem->url }}">{{ $menuItem->label }}</a>@endforeach
@foreach($footerPages as $footerPage)
@php($footerTranslation = $footerPage->translations->firstWhere('locale', app()->getLocale()) ?? $footerPage->translations->firstWhere('locale', $fallbackLocale))
@if($footerTranslation)<a href="{{ route('cms.pages.show',$footerPage->slug) }}">{{ $footerTranslation->title }}</a>@endif
@endforeach
</nav></footer>
@endif
</main>
<script>
(function(){
 const category=document.querySelector('select[name="category"]');
 if(!category)return;
 category.addEventListener('change',function(){
  document.querySelectorAll('[name^="attributes["]').forEach(field=>{
   if(field.tagName==='SELECT')field.selectedIndex=0;else field.value='';
  });
  category.form.submit();
 });
})();
</script>
</body></html>

<!doctype html>
<html lang="{{ str_replace('_','-',app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(),0,2),['fa','ar','he','ur'],true) ? 'rtl' : 'ltr' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $translation->meta_title ?: $translation->title }} — NEXORA GLOBAL</title>
@if($translation->meta_description)<meta name="description" content="{{ $translation->meta_description }}">@endif
<style>body{font-family:system-ui,sans-serif;line-height:1.7;color:#182230;margin:0;background:#f8fafc}header,main{max-width:1000px;margin:auto;padding:20px}header{background:#152238;max-width:none}main{min-height:65vh}.content{background:white;padding:24px;border-radius:12px;margin:16px 0}img{max-width:100%;height:auto;border-radius:10px}.cta{display:inline-block;background:#1d5eaa;color:white;padding:10px 16px;border-radius:7px;text-decoration:none}</style></head>
<body><header style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap"><a href="{{ route('home') }}" style="color:white;text-decoration:none;font-weight:bold">NEXORA GLOBAL</a><nav style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">@foreach($headerMenu as $menuItem)<a style="color:white" href="{{ $menuItem->url }}">{{ $menuItem->label }}</a>@endforeach<form method="post" action="{{ route('locale.switch') }}">@csrf<select name="locale" aria-label="Language" onchange="this.form.submit()">@foreach($locales as $locale)<option value="{{ $locale->code }}" @selected(app()->getLocale()===$locale->code)>{{ $locale->native_name }}</option>@endforeach</select></form></nav></header>
<main><article class="content"><h1>{{ $translation->title }}</h1>
@foreach($translation->content_blocks ?? [] as $block)
@if(($block['type'] ?? '')==='heading')<h2>{{ $block['text'] ?? '' }}</h2>
@elseif(($block['type'] ?? '')==='paragraph')<p>{{ $block['text'] ?? '' }}</p>
@elseif(($block['type'] ?? '')==='image' && !empty($block['url']))<img src="{{ $block['url'] }}" alt="{{ $block['alt'] ?? '' }}" loading="lazy">
@elseif(($block['type'] ?? '')==='button' && !empty($block['url']))<p><a class="cta" href="{{ $block['url'] }}">{{ $block['text'] ?? 'Learn more' }}</a></p>@endif
@endforeach
</article>
@if($footerPages->isNotEmpty() || $footerMenu->isNotEmpty())<footer class="content"><strong>Information</strong><p>@foreach($footerMenu as $menuItem)<a href="{{ $menuItem->url }}">{{ $menuItem->label }}</a> · @endforeach @foreach($footerPages as $footerPage)@php($footerTranslation = $footerPage->translations->firstWhere('locale', app()->getLocale()) ?? $footerPage->translations->firstWhere('locale', $fallbackLocale))@if($footerTranslation)<a href="{{ route('cms.pages.show',$footerPage->slug) }}">{{ $footerTranslation->title }}</a> · @endif @endforeach</p></footer>@endif
</main></body></html>

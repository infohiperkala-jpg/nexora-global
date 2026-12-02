@extends('storefront.layout')

@section('title', __('NEXORA GLOBAL — بازار جهانی'))

@push('styles')
<style>
.nx-home{--nx-blue:#155eef;--nx-navy:#071a3b;max-width:1480px;padding-top:18px}
.nx-topline{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:8px 0;color:var(--nx-muted);font-size:11px}
.nx-topline-group{display:flex;gap:20px;align-items:center;flex-wrap:wrap}
.nx-masthead{display:grid;grid-template-columns:auto minmax(220px,1fr) auto;gap:28px;align-items:center;padding:17px 0;border-block:1px solid var(--nx-line)}
.nx-logo{display:flex;align-items:center;gap:10px;font-weight:900;letter-spacing:.08em;font-size:23px;white-space:nowrap}
.nx-logo-mark{width:42px;height:36px;display:grid;place-items:center;color:#fff;font-size:25px;font-weight:900;font-style:italic;background:linear-gradient(135deg,#0877ff,#1427a8);clip-path:polygon(0 100%,25% 0,48% 0,65% 43%,84% 0,100% 0,77% 100%,56% 100%,42% 60%,27% 100%)}
.nx-logo small{display:block;font-size:9px;letter-spacing:.42em;line-height:1.2;text-align:center}
.nx-search{display:flex;max-width:640px;width:100%;margin:auto;border:1px solid var(--nx-line);border-radius:999px;background:var(--nx-surface-2);padding:4px}
.nx-search input{flex:1;min-width:0;border:0!important;outline:0;background:transparent!important;color:var(--nx-ink);padding:10px 18px;font:inherit;font-size:13px}
.nx-search button{width:44px;height:42px;border:0;border-radius:50%;background:#155eef;color:white;font-size:19px;cursor:pointer}
.nx-tools{display:flex;align-items:center;gap:17px;font-size:12px;font-weight:700;white-space:nowrap}
.nx-tools a{display:flex;align-items:center;gap:6px}
.nx-nav{display:flex;justify-content:center;align-items:center;gap:clamp(15px,3vw,42px);padding:13px 0;color:var(--nx-ink);font-size:13px;font-weight:700}
.nx-nav a:hover{color:#155eef}
.nx-hero{position:relative;min-height:390px;overflow:hidden;border-radius:18px;background:radial-gradient(circle at 68% 45%,#1358b8 0,#092a65 32%,#061632 72%);color:#fff;display:grid;grid-template-columns:1.05fr .95fr;align-items:center;isolation:isolate}
.nx-hero:before{content:"";position:absolute;inset:0;z-index:-1;background:linear-gradient(90deg,rgba(4,17,43,.08),rgba(4,17,43,.22) 42%,#061632 100%)}
.nx-hero-track,.nx-hero-slide{position:absolute;inset:0}.nx-hero-slide{opacity:0;visibility:hidden;transition:opacity .45s ease}.nx-hero-slide.is-active{opacity:1;visibility:visible}.nx-hero-image{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:-2}.nx-hero-slide:after{content:"";position:absolute;inset:0;background:linear-gradient(90deg,rgba(4,17,43,.08),rgba(4,17,43,.2) 42%,#061632 100%);z-index:-1}.nx-hero-copy{position:relative;z-index:2;padding:clamp(30px,5vw,76px);max-width:720px;height:100%;display:flex;flex-direction:column;justify-content:center}.nx-hero-aside{position:relative;z-index:2;justify-self:end}.nx-hero-controls{position:absolute;left:22px;bottom:20px;display:flex;align-items:center;gap:12px;z-index:3}.nx-hero-controls>button{width:34px;height:34px;border:1px solid #ffffff65;border-radius:50%;background:#071a39aa;color:#fff;font-size:23px;cursor:pointer}.nx-hero-controls [data-nx-dots]{display:flex;gap:6px}.nx-hero-controls [data-nx-dot]{width:8px;height:8px;padding:0;border:0;border-radius:20px;background:#ffffff75;cursor:pointer}.nx-hero-controls [data-nx-dot][aria-current=true]{width:24px;background:#fff}.nx-locale-label{display:inline;font-size:11px}.nx-topline select{background:transparent;color:inherit;border:0;padding:2px 4px;font:inherit;font-size:11px}
.nx-hero-copy{padding:clamp(30px,5vw,76px);max-width:720px}
.nx-hero-kicker{font-size:12px;letter-spacing:.3em;color:#9fc7ff;font-weight:800}
.nx-hero h1{font-size:clamp(34px,5vw,66px);line-height:1.25;letter-spacing:-.04em;margin:15px 0;font-weight:900}
.nx-hero h1 em{font-style:normal;color:#38a5ff}
.nx-hero p{font-size:15px;color:#d4e4ff;line-height:2;margin:0 0 24px}
.nx-hero-actions{display:flex;gap:12px;flex-wrap:wrap}
.nx-hero-actions a{padding:12px 22px;border-radius:999px;font-size:13px;font-weight:800}
.nx-primary{background:#1264f5;color:#fff;box-shadow:0 8px 25px #1264f566}
.nx-ghost{border:1px solid #ffffff70;color:#fff}
.nx-hero-aside{justify-self:end;margin:28px;padding:22px;border:1px solid #ffffff35;background:#061b3c99;backdrop-filter:blur(10px);border-radius:18px;min-width:190px}
.nx-hero-aside strong{display:block;font-size:14px;margin-bottom:12px}
.nx-hero-aside span{display:block;padding:8px 0;color:#d8e6ff;font-size:12px;border-top:1px solid #ffffff20}
.nx-service-strip{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin:15px 0 26px}
.nx-service{display:flex;align-items:center;gap:12px;padding:15px 17px;border:1px solid var(--nx-line);border-radius:13px;background:var(--nx-surface);min-width:0}
.nx-service-icon{width:42px;height:42px;flex:0 0 42px;display:grid;place-items:center;border-radius:12px;background:#155eef12;color:#155eef;font-size:22px}
.nx-service b{display:block;font-size:12px}.nx-service small{display:block;color:var(--nx-muted);font-size:10px;margin-top:3px}
.nx-home-section{margin:30px 0}
.nx-section-head{display:flex;align-items:end;justify-content:space-between;gap:16px;margin-bottom:16px}
.nx-section-head h2{margin:0;font-size:clamp(21px,2.4vw,30px);font-weight:900}
.nx-section-head a{color:#155eef;font-size:12px;font-weight:800;white-space:nowrap}
.nx-category-grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:12px}
.nx-category{display:flex;align-items:center;justify-content:space-between;gap:8px;min-height:105px;padding:14px;border:1px solid var(--nx-line);border-radius:14px;background:var(--nx-surface);transition:transform .2s,border-color .2s}
.nx-category:hover{transform:translateY(-3px);border-color:#155eef}
.nx-category-symbol{font-size:27px;color:#155eef}.nx-category:nth-child(6n+1){background:linear-gradient(135deg,var(--nx-surface),#e9edff)}.nx-category:nth-child(6n+2){background:linear-gradient(135deg,var(--nx-surface),#e4f3ff)}.nx-category:nth-child(6n+3){background:linear-gradient(135deg,var(--nx-surface),#f1eaff)}.nx-category:nth-child(6n+4){background:linear-gradient(135deg,var(--nx-surface),#e5f7ef)}.nx-category:nth-child(6n+5){background:linear-gradient(135deg,var(--nx-surface),#fff1df)}.nx-category:nth-child(6n){background:linear-gradient(135deg,var(--nx-surface),#ffeaf1)}.nx-category strong{font-size:12px;line-height:1.6}
.nx-feature-layout{display:grid;grid-template-columns:minmax(0,1fr) 260px;gap:18px;align-items:stretch}
.nx-products{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
.nx-product{position:relative;min-width:0;overflow:hidden;border:1px solid var(--nx-line);border-radius:14px;background:var(--nx-surface);transition:transform .2s,box-shadow .2s}
.nx-product:hover{transform:translateY(-3px);box-shadow:var(--nx-shadow)}
.nx-product-image{height:185px;background:var(--nx-surface-2);display:grid;place-items:center;overflow:hidden}
.nx-product-image img{width:100%;height:100%;object-fit:contain;mix-blend-mode:multiply}
:root[data-theme=dark] .nx-product-image img{mix-blend-mode:normal}
.nx-product-info{padding:13px}
.nx-product-info h3{font-size:12px;line-height:1.8;margin:0 0 5px;min-height:42px}
.nx-product-info p{font-size:10px;color:var(--nx-muted);margin:0}
.nx-product-price{margin-top:9px;color:#155eef;font-size:13px;font-weight:900;display:flex;align-items:center;gap:7px;flex-wrap:wrap}.nx-product-price del{color:var(--nx-muted);font-size:10px;font-weight:500}.nx-discount{display:inline-flex;padding:2px 6px;border-radius:20px;background:#e5484d;color:#fff;font-size:9px;font-weight:800}
.nx-promo-stack{display:grid;grid-template-rows:1fr 1fr;gap:12px}
.nx-promo{position:relative;min-height:145px;overflow:hidden;border-radius:14px;padding:19px;color:#fff;background:linear-gradient(135deg,#5624d8,#0a2b70);display:flex;flex-direction:column;justify-content:space-between}
.nx-promo:nth-child(2){background:linear-gradient(135deg,#087d9e,#102e67)}
.nx-promo b{font-size:16px;max-width:170px;line-height:1.5}.nx-promo a{font-size:11px;font-weight:800;color:#fff}
.nx-brand-row{display:flex;justify-content:space-around;align-items:center;gap:20px;flex-wrap:wrap;padding:24px;border-radius:14px;background:var(--nx-surface-2);color:var(--nx-muted);font-size:19px;font-weight:900;letter-spacing:.08em}
.nx-newsletter{margin:32px 0;padding:26px;border-radius:16px;background:linear-gradient(110deg,#081b42,#173fa0);color:#fff;display:flex;align-items:center;justify-content:space-between;gap:18px}
.nx-newsletter h2{margin:0;font-size:21px}.nx-newsletter p{margin:4px 0 0;color:#cbdcff;font-size:12px}
.nx-newsletter a{background:#fff;color:#12316c;border-radius:999px;padding:11px 20px;font-size:12px;font-weight:900;white-space:nowrap}
.nx-empty{padding:25px;border:1px dashed var(--nx-line);border-radius:12px;color:var(--nx-muted);font-size:13px}
@media(max-width:1000px){.nx-category-grid{grid-template-columns:repeat(3,1fr)}.nx-feature-layout{grid-template-columns:1fr}.nx-promo-stack{grid-template-columns:1fr 1fr;grid-template-rows:auto}.nx-products{grid-template-columns:repeat(3,minmax(0,1fr))}.nx-hero{min-height:350px}.nx-service-strip{grid-template-columns:repeat(2,1fr)}}
@media(max-width:650px){.nx-hero-controls{left:12px;bottom:12px}.nx-home{padding-top:8px}.nx-topline{font-size:10px}.nx-masthead{grid-template-columns:1fr auto;gap:12px}.nx-logo{font-size:18px}.nx-logo-mark{width:34px;height:30px}.nx-search{grid-column:1/-1;grid-row:2}.nx-tools{gap:12px}.nx-tools span{display:none}.nx-nav{justify-content:flex-start;overflow-x:auto;white-space:nowrap;padding:12px 2px}.nx-hero{grid-template-columns:1fr;min-height:430px}.nx-hero-copy{padding:28px 22px}.nx-hero h1{font-size:37px}.nx-hero-aside{display:none}.nx-service-strip{gap:7px}.nx-service{padding:10px;gap:8px}.nx-service-icon{width:34px;height:34px;flex-basis:34px;font-size:18px}.nx-service b{font-size:10px}.nx-service small{font-size:9px}.nx-category-grid{grid-template-columns:repeat(2,1fr);gap:8px}.nx-category{min-height:85px;padding:10px}.nx-category-symbol{font-size:23px}.nx-products{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.nx-product-image{height:150px}.nx-product-info{padding:10px}.nx-promo-stack{grid-template-columns:1fr 1fr}.nx-promo{min-height:140px;padding:13px}.nx-promo b{font-size:13px}.nx-newsletter{align-items:flex-start;flex-direction:column}.nx-brand-row{font-size:14px;padding:18px}}

/* Reference-led Nexora homepage composition */
.nx-home{max-width:1480px!important;padding-inline:clamp(14px,2.7vw,42px)!important;padding-top:0!important}
.nx-topline{margin-inline:calc(clamp(14px,2.7vw,42px)*-1);padding:7px clamp(14px,2.7vw,42px);background:#071a39;color:#eaf2ff}
.nx-masthead{border:0;padding:14px 0 16px;grid-template-columns:220px minmax(240px,1fr) 220px;gap:24px}
.nx-logo{font-size:25px;color:#0b1c3c}.nx-logo-mark{width:48px;height:42px}
.nx-search{max-width:600px;background:#f0f3fb;border-color:#e4e9f4;box-shadow:0 3px 14px #18376d0b}
.nx-search input{text-align:start}.nx-tools{justify-content:flex-end;gap:18px}.nx-tools a{font-size:12px}
.nx-nav{margin-inline:calc(clamp(14px,2.7vw,42px)*-1);padding:13px clamp(14px,2.7vw,42px);border-top:1px solid #e8edf7;border-bottom:1px solid #e8edf7;background:#fff;gap:clamp(16px,3vw,42px)}
.nx-hero{margin:0 calc(clamp(14px,2.7vw,42px)*-1);border-radius:0;min-height:clamp(340px,31vw,470px);grid-template-columns:1fr}
.nx-hero-copy{width:min(58%,760px);margin-inline-start:auto;padding:clamp(28px,5vw,76px)}
.nx-hero h1{font-size:clamp(36px,4.4vw,64px);max-width:650px}
.nx-hero-aside{margin-inline-end:clamp(18px,3vw,46px);min-width:190px}
.nx-service-strip{grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin:15px 0 24px}
.nx-service{justify-content:center;min-height:76px;border-radius:15px;box-shadow:0 6px 20px #173a7608}
.nx-service-icon{width:46px;height:46px;flex-basis:46px;border-radius:50%;font-size:24px}
.nx-home-promo-band{display:grid;grid-template-columns:minmax(0,1.1fr) 220px minmax(0,1fr);gap:16px;margin:22px 0 28px;align-items:stretch}
.nx-promo-tile{min-height:190px;padding:22px 25px;border-radius:16px;display:flex;flex-direction:column;align-items:flex-start;justify-content:center;gap:7px;color:#fff;overflow:hidden;position:relative;isolation:isolate}
.nx-promo-tile:after{content:"";position:absolute;inset:0;z-index:-1;background:linear-gradient(90deg,#061a3a 0%,#092a61dd 52%,#092a6122 100%)}
.nx-promo-building{background:#071b3d url('{{ asset('images/nexora-promo-building.svg') }}') center/cover no-repeat}
.nx-promo-products{background:#dce7ff url('{{ asset('images/nexora-promo-tech.svg') }}') center/cover no-repeat;color:#101d35}
.nx-promo-products:after{background:linear-gradient(90deg,#f3f5ff 0%,#f1f3ffdb 48%,#e4e9ff22 100%)}
.nx-promo-eyebrow{font-size:10px;letter-spacing:.2em;font-weight:800;color:#9fc8ff}
.nx-promo-tile strong{font-size:clamp(20px,2vw,29px);font-weight:900;line-height:1.45}
.nx-promo-tile small{font-size:12px;opacity:.86}
.nx-promo-tile>b{margin-top:8px;padding:8px 14px;background:#fff;color:#102b60;border-radius:99px;font-size:11px}
.nx-promo-stats{display:grid;align-content:stretch;gap:8px}
.nx-promo-stats>div{display:grid;grid-template-columns:42px 1fr;grid-template-rows:auto auto;column-gap:9px;align-content:center;padding:8px 12px;border:1px solid var(--nx-line);border-radius:13px;background:var(--nx-surface);text-align:start}
.nx-promo-stats i{grid-row:1/3;align-self:center;display:grid;place-items:center;width:40px;height:40px;border-radius:12px;background:#155eef12;color:#155eef;font-size:22px;font-style:normal}
.nx-promo-stats strong{font-size:15px}.nx-promo-stats span{font-size:10px;color:var(--nx-muted)}
.nx-section-head h2{position:relative;padding-bottom:9px}.nx-section-head h2:after{content:"";position:absolute;bottom:0;inset-inline-start:0;width:54px;height:3px;background:#155eef;border-radius:3px}
.nx-category-grid{grid-template-columns:repeat(6,minmax(0,1fr));gap:11px}
.nx-category{min-height:116px;flex-direction:column-reverse;justify-content:center;align-items:center;text-align:center;border-radius:15px;gap:8px}
.nx-category-symbol{font-size:32px}.nx-category strong{font-size:12px}
.nx-products{grid-template-columns:repeat(4,minmax(0,1fr));gap:14px}
.nx-product{border-radius:15px}.nx-product-image{height:205px}.nx-product-info{padding:14px}
.nx-promo{border-radius:15px}
.nx-brand-row{border:1px solid var(--nx-line);background:var(--nx-surface-2);border-radius:14px}
@media(max-width:1050px){.nx-masthead{grid-template-columns:180px minmax(200px,1fr) auto}.nx-home-promo-band{grid-template-columns:1fr 190px 1fr}.nx-category-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:760px){.nx-masthead{grid-template-columns:1fr auto}.nx-tools{gap:10px}.nx-nav{justify-content:flex-start}.nx-hero{min-height:410px}.nx-hero-copy{width:75%;margin-inline-start:0;padding:26px 20px}.nx-hero-aside{display:none}.nx-service-strip{grid-template-columns:repeat(2,minmax(0,1fr))}.nx-home-promo-band{grid-template-columns:1fr 1fr}.nx-promo-stats{grid-column:1/-1;grid-row:2;grid-template-columns:repeat(3,1fr)}.nx-promo-stats>div{grid-template-columns:1fr;justify-items:center;text-align:center}.nx-promo-stats i{grid-row:auto}.nx-products{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:520px){.nx-home{padding-inline:12px!important}.nx-topline{margin-inline:-12px;padding-inline:12px}.nx-masthead{padding-block:12px}.nx-logo{font-size:19px}.nx-logo-mark{width:36px;height:32px}.nx-tools a{font-size:10px}.nx-nav{margin-inline:-12px;padding-inline:12px}.nx-hero{margin-inline:-12px;min-height:390px}.nx-hero-copy{width:100%;padding:24px 18px}.nx-hero h1{font-size:34px}.nx-hero p{font-size:12px}.nx-home-promo-band{gap:8px}.nx-promo-tile{min-height:155px;padding:14px}.nx-promo-tile strong{font-size:17px}.nx-promo-tile small{font-size:10px}.nx-promo-stats{gap:5px}.nx-promo-stats>div{padding:8px 4px}.nx-promo-stats i{width:30px;height:30px;font-size:17px}.nx-promo-stats strong{font-size:12px}.nx-promo-stats span{font-size:9px}.nx-category-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.nx-category{min-height:100px}.nx-product-image{height:155px}.nx-promo-stack{grid-template-columns:1fr 1fr}}


/* Reference four: side promotions, four featured products and newsletter rail */
.nx-home-promo-band{display:none!important}
.nx-feature-layout{grid-template-columns:minmax(170px,220px) minmax(0,1fr) minmax(170px,220px);gap:16px;align-items:stretch}
.nx-promo-stack{grid-column:1;grid-row:1;grid-template-rows:1fr 1fr;gap:12px}
.nx-feature-products{grid-column:2;min-width:0}
.nx-products{grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
.nx-product-image{height:clamp(150px,14vw,205px)}
.nx-promo-headphones{background:linear-gradient(135deg,#102c62,#7b39d4)}
.nx-promo-vendors{background:linear-gradient(135deg,#087d9e,#102e67)}
.nx-newsletter-card{grid-column:3;grid-row:1;min-width:0;border-radius:16px;padding:22px;background:linear-gradient(155deg,#071a3b,#102f70);color:#fff;display:flex;flex-direction:column;align-items:flex-start;justify-content:center;gap:12px;text-align:start}
.nx-newsletter-icon{width:48px;height:48px;display:grid;place-items:center;border-radius:14px;background:#155eef;color:#fff;font-size:26px}
.nx-newsletter-card h3{margin:0;font-size:19px;font-weight:900}
.nx-newsletter-card p{margin:0;color:#d4e4ff;font-size:12px;line-height:2}
.nx-newsletter-card a{margin-top:5px;padding:10px 16px;border-radius:999px;background:#155eef;color:#fff;font-size:12px;font-weight:800}
@media(max-width:1100px){.nx-feature-layout{grid-template-columns:190px minmax(0,1fr)}.nx-promo-stack{grid-column:1;grid-row:1}.nx-feature-products{grid-column:2}.nx-newsletter-card{grid-column:1/-1;grid-row:2;min-height:145px}}
@media(max-width:760px){.nx-feature-layout{grid-template-columns:1fr}.nx-promo-stack{grid-column:1;grid-row:auto;grid-template-columns:1fr 1fr;grid-template-rows:auto}.nx-feature-products,.nx-newsletter-card{grid-column:1;grid-row:auto}.nx-products{grid-template-columns:repeat(2,minmax(0,1fr))}.nx-newsletter-card{min-height:180px}}

/* Reference four: side promotions, four product cards and newsletter rail */
.nx-home-promo-band{display:none!important}
.nx-feature-layout{grid-template-columns:minmax(170px,220px) minmax(0,1fr) minmax(170px,220px);gap:16px;align-items:stretch}
.nx-promo-stack{grid-column:1;grid-row:1;grid-template-rows:1fr 1fr;gap:12px}
.nx-feature-products{grid-column:2;min-width:0}
.nx-products{grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
.nx-product-image{height:clamp(150px,14vw,205px)}
.nx-promo-headphones{background:linear-gradient(135deg,#102c62,#7b39d4)}
.nx-promo-vendors{background:linear-gradient(135deg,#087d9e,#102e67)}
.nx-newsletter-card{grid-column:3;grid-row:1;min-width:0;border-radius:16px;padding:22px;background:linear-gradient(155deg,#071a3b,#102f70);color:#fff;display:flex;flex-direction:column;align-items:flex-start;justify-content:center;gap:12px;text-align:start}
.nx-newsletter-icon{width:48px;height:48px;display:grid;place-items:center;border-radius:14px;background:#155eef;color:#fff;font-size:26px}
.nx-newsletter-card h3{margin:0;font-size:19px;font-weight:900}
.nx-newsletter-card p{margin:0;color:#d4e4ff;font-size:12px;line-height:2}
.nx-newsletter-card a{margin-top:5px;padding:10px 16px;border-radius:999px;background:#155eef;color:#fff;font-size:12px;font-weight:800}
@media(max-width:1100px){.nx-feature-layout{grid-template-columns:190px minmax(0,1fr)}.nx-promo-stack{grid-column:1;grid-row:1}.nx-feature-products{grid-column:2}.nx-newsletter-card{grid-column:1/-1;grid-row:2;min-height:145px}}
@media(max-width:760px){.nx-feature-layout{grid-template-columns:1fr}.nx-promo-stack{grid-column:1;grid-row:auto;grid-template-columns:1fr 1fr;grid-template-rows:auto}.nx-feature-products,.nx-newsletter-card{grid-column:1;grid-row:auto}.nx-products{grid-template-columns:repeat(2,minmax(0,1fr))}.nx-newsletter-card{min-height:180px}}
</style>
@endpush

@section('content')
<main class="container nx-home">
    <div class="nx-topline">
        <div class="nx-topline-group"><span>✧ {{ __('مرکز پشتیبانی و راهنمایی') }}</span></div>
        <div class="nx-topline-group"><form method="post" action="{{ route('locale.switch') }}">@csrf<label class="nx-locale-label" for="nx-locale">{{ __('زبان') }}</label><select id="nx-locale" name="locale" onchange="this.form.submit()">@foreach($locales as $locale)<option value="{{ $locale->code }}" @selected(app()->getLocale()===$locale->code)>{{ $locale->native_name }}</option>@endforeach</select></form><span>{{ __('تجارت جهانی، بدون مرز') }}</span></div>
    </div>

    <div class="nx-masthead">
        <a class="nx-logo" href="{{ route('home') }}"><span class="nx-logo-mark">N</span><span>NEXORA<small>GLOBAL</small></span></a>
        <form class="nx-search" method="get" action="{{ route('catalog.index') }}">
            <input type="search" name="q" maxlength="120" placeholder="{{ __('جستجو در میان میلیون‌ها محصول...') }}" aria-label="{{ __('جستجوی محصولات') }}">
            <button type="submit" aria-label="{{ __('جستجو') }}">⌕</button>
        </form>
        <div class="nx-tools">
            <a href="{{ route('login') }}">♙ <span>{{ __('ورود / ثبت‌نام') }}</span></a>
            @auth
                <a href="{{ route('cart.index') }}">🛒 <span>{{ __('سبد خرید') }}</span></a>
                <a href="{{ route('orders.index') }}">▤ <span>{{ __('سفارش‌ها') }}</span></a>
            @else
                <a href="{{ route('login') }}">🛒 <span>{{ __('سبد خرید') }}</span></a>
            @endauth
            <button class="theme-toggle" type="button" data-theme-toggle aria-pressed="false">◐</button>
        </div>
    </div>

    <nav class="nx-nav" aria-label="{{ __('منوی اصلی') }}">
        <a href="{{ route('home') }}">{{ __('صفحه اصلی') }}</a>
        <a href="{{ route('catalog.index') }}">{{ __('فروشگاه') }}</a>
        <a href="{{ route('catalog.index') }}">{{ __('دسته‌بندی‌ها') }}</a>
        @foreach($headerMenus as $item)<a href="{{ $item->url }}">{{ $item->label }}</a>@endforeach
        <a href="{{ route('register') }}">{{ __('فروشندگان') }}</a>
        <a href="{{ route('catalog.index') }}">{{ __('پیشنهادهای ویژه') }}</a>
    </nav>

    <section class="nx-hero" data-nx-carousel>
        <div class="nx-hero-track">
            @forelse($banners as $banner)
                @php($bannerTranslation = $banner->translations->firstWhere('locale', app()->getLocale()) ?? $banner->translations->firstWhere('locale', config('app.fallback_locale', 'en')))
                <article class="nx-hero-slide {{ $loop->first ? 'is-active' : '' }}" data-nx-slide>
                    <img class="nx-hero-image" src="{{ $banner->image_path ? asset($banner->image_path) : asset('images/nexora-global-hero.svg') }}" alt="{{ $bannerTranslation?->title ?? __('نکسورا گلوبال — تجارت جهانی') }}">
                    <div class="nx-hero-copy"><div class="nx-hero-kicker">N E X O R A &nbsp; G L O B A L</div>
                        <h1>{{ $bannerTranslation?->title ?: __('دسترسی به بهترین محصولات') }}<br><em>{{ $bannerTranslation?->subtitle ?: __('از سراسر جهان') }}</em></h1>
                        <p>{{ __('خرید، فروش و تجارت بین‌المللی؛ سریع، امن و مطمئن با نکساورا گلوبال.') }}</p>
                        <div class="nx-hero-actions"><a class="nx-primary" href="{{ $banner->target_url ?: route('catalog.index') }}">{{ $bannerTranslation?->button_label ?: __('مشاهده فروشگاه') }}　→</a><a class="nx-ghost" href="{{ route('catalog.index') }}">{{ __('کشف محصولات') }}</a></div>
                    </div>
                </article>
            @empty
                <article class="nx-hero-slide is-active" data-nx-slide><img class="nx-hero-image" src="{{ asset('images/nexora-global-hero.svg') }}" alt="{{ __('نکسورا گلوبال — تجارت جهانی') }}">
                    <div class="nx-hero-copy"><div class="nx-hero-kicker">N E X O R A &nbsp; G L O B A L</div><h1>{{ __('دسترسی به بهترین محصولات') }}<br><em>{{ __('از سراسر جهان') }}</em></h1><p>{{ __('خرید، فروش و تجارت بین‌المللی؛ سریع، امن و مطمئن با نکساورا گلوبال.') }}</p><div class="nx-hero-actions"><a class="nx-primary" href="{{ route('catalog.index') }}">{{ __('مشاهده فروشگاه') }}　→</a><a class="nx-ghost" href="{{ route('catalog.index') }}">{{ __('کشف محصولات') }}</a></div></div>
                </article>
            @endforelse
        </div>
        <aside class="nx-hero-aside"><strong>{{ __('تجارت جهانی با اطمینان') }}</strong><span>✓ {{ __('پرداخت امن بین‌المللی') }}</span><span>✓ {{ __('فروشندگان تأییدشده') }}</span><span>✓ {{ __('پشتیبانی حرفه‌ای') }}</span></aside>
        @if($banners->count() > 1)
            <div class="nx-hero-controls"><button type="button" data-nx-prev aria-label="{{ __('اسلاید قبلی') }}">‹</button><div data-nx-dots>@foreach($banners as $banner)<button type="button" data-nx-dot="{{ $loop->index }}" aria-label="{{ __('نمایش اسلاید') }} {{ $loop->iteration }}" @if($loop->first) aria-current="true" @endif></button>@endforeach</div><button type="button" data-nx-next aria-label="{{ __('اسلاید بعدی') }}">›</button></div>
        @endif
    </section>
    <script>
    (()=>{const root=document.querySelector('[data-nx-carousel]');if(!root)return;const slides=[...root.querySelectorAll('[data-nx-slide]')];if(slides.length<2)return;let active=0;const dots=[...root.querySelectorAll('[data-nx-dot]')];const show=(n)=>{active=(n+slides.length)%slides.length;slides.forEach((s,i)=>s.classList.toggle('is-active',i===active));dots.forEach((d,i)=>{if(i===active)d.setAttribute('aria-current','true');else d.removeAttribute('aria-current')})};root.querySelector('[data-nx-prev]')?.addEventListener('click',()=>show(active-1));root.querySelector('[data-nx-next]')?.addEventListener('click',()=>show(active+1));dots.forEach(d=>d.addEventListener('click',()=>show(Number(d.dataset.nxDot))));})();
    </script>

    <section class="nx-service-strip" aria-label="{{ __('مزایای خرید') }}">
        <div class="nx-service"><span class="nx-service-icon">♢</span><div><b>{{ __('پرداخت امن') }}</b><small>{{ __('تراکنش مطمئن و شفاف') }}</small></div></div>
        <div class="nx-service"><span class="nx-service-icon">♧</span><div><b>{{ __('پشتیبانی حرفه‌ای') }}</b><small>{{ __('همیشه در کنار شما') }}</small></div></div>
        <div class="nx-service"><span class="nx-service-icon">◎</span><div><b>{{ __('حمل‌ونقل جهانی') }}</b><small>{{ __('ارسال به سراسر کشورها') }}</small></div></div>
        <div class="nx-service"><span class="nx-service-icon">✧</span><div><b>{{ __('تضمین اصالت کالا') }}</b><small>{{ __('کیفیت و بازگشت وجه') }}</small></div></div>
    </section>




    <section class="nx-home-section">
        <div class="nx-section-head"><h2>{{ __('محصولات منتخب') }}</h2><a href="{{ route('catalog.index') }}">{{ __('مشاهده همه محصولات') }} ←</a></div>
        <div class="nx-feature-layout">
            <aside class="nx-promo-stack" aria-label="{{ __('پیشنهادهای ویژه') }}">
                <div class="nx-promo nx-promo-headphones"><b>{{ __('تخفیف‌های ویژهٔ محصولات منتخب') }}</b><a href="{{ route('catalog.index') }}">{{ __('مشاهده پیشنهادها') }} ←</a></div>
                <div class="nx-promo nx-promo-vendors"><b>{{ __('فروشنده شوید و به بازار جهانی بپیوندید') }}</b><a href="{{ route('register') }}">{{ __('شروع همکاری') }} ←</a></div>
            </aside>
                        <div class="nx-feature-products">
                @if($products->isNotEmpty())
                    <div class="nx-products">
                        @foreach($products->take(4) as $product)
                            <article class="nx-product">
                                <a href="{{ route('catalog.show', $product) }}">
                                    <div class="nx-product-image">
                                        @if($product->images->first())
                                            <img src="{{ asset($product->images->first()->path) }}" alt="{{ $product->images->first()->alt_text ?? $product->localized_name }}" loading="lazy">
                                        @else
                                            <span class="nx-category-symbol">◇</span>
                                        @endif
                                    </div>
                                    <div class="nx-product-info">
                                        <h3>{{ $product->localized_name }}</h3>
                                        <p>{{ $product->store->name ?? __('فروشنده بازار') }}</p>
                                        @if($product->prices->isNotEmpty())
                                            @php($featuredPrice = $product->prices->first())
                                            <div class="nx-product-price">{{ $featuredPrice->currency_code }} {{ number_format((float) $featuredPrice->amount, 2) }}
                                                @if($featuredPrice->compare_at_amount && (float) $featuredPrice->compare_at_amount > (float) $featuredPrice->amount)
                                                    <del>{{ number_format((float) $featuredPrice->compare_at_amount, 2) }}</del>
                                                    <span class="nx-discount">{{ (int) round((1 - ((float) $featuredPrice->amount / (float) $featuredPrice->compare_at_amount)) * 100) }}٪ {{ __('تخفیف') }}</span>
                                                @endif
                                            </div>
                                        @else
                                            <div class="nx-product-price">{{ __('استعلام قیمت') }}</div>
                                        @endif
                                    </div>
                                </a>
                            </article>
                        @endforeach
                    </div>
                @else
                    <div class="nx-empty">{{ __('هنوز محصول تأییدشده‌ای منتشر نشده است.') }}</div>
                @endif
            </div>
            <aside class="nx-newsletter-card">
                <span class="nx-newsletter-icon" aria-hidden="true">✉</span>
                <h3>{{ __('عضویت در خبرنامه') }}</h3>
                <p>{{ __('برای دریافت تازه‌ترین پیشنهادها و محصولات بازار جهانی، فروشگاه را دنبال کنید.') }}</p>
                <a href="{{ route('catalog.index') }}">{{ __('مشاهده محصولات') }} ←</a>
            </aside>
        </div>aside>
        </div>
    </section>

    <section class="nx-home-section">
        <div class="nx-section-head"><h2>{{ __('برندهای معتبر جهانی') }}</h2></div>
        <div class="nx-brand-row"><span>SAMSUNG</span><span></span><span>mi</span><span>ASUS</span><span>HUAWEI</span><span>SONY</span><span>DELL</span><span>LG</span></div>
    </section>

    <section class="nx-home-section">
        <div class="nx-section-head"><h2>{{ __('دسته‌بندی‌های محبوب') }}</h2><a href="{{ route('catalog.index') }}">{{ __('مشاهده همه دسته‌ها') }} ←</a></div>
        @if($categories->isNotEmpty())
            <div class="nx-category-grid">
                @foreach($categories as $category)
                    <a class="nx-category" href="{{ route('catalog.index', ['category' => $category->id]) }}">
                        <strong>{{ $category->localized_name }}</strong><span class="nx-category-symbol">{{ ['💻','🎧','📱','⌚','☕','👟','🎮','🧸','📷','👜','⚽','🌿'][$loop->index % 12] }}</span>
                    </a>
                @endforeach
            </div>
        @else
            <div class="nx-empty">{{ __('دسته‌بندی‌ها پس از فعال‌سازی توسط مدیر بازار در این بخش نمایش داده می‌شوند.') }}</div>
        @endif
    </section>


</main>
@endsection
    <script>
    (()=>{const root=document.querySelector('[data-nx-carousel]');if(!root)return;const slides=[...root.querySelectorAll('[data-nx-slide]')];if(slides.length<2)return;let active=0;const dots=[...root.querySelectorAll('[data-nx-dot]')];const show=(n)=>{active=(n+slides.length)%slides.length;slides.forEach((s,i)=>s.classList.toggle('is-active',i===active));dots.forEach((d,i)=>{if(i===active)d.setAttribute('aria-current','true');else d.removeAttribute('aria-current')})};root.querySelector('[data-nx-prev]')?.addEventListener('click',()=>show(active-1));root.querySelector('[data-nx-next]')?.addEventListener('click',()=>show(active+1));dots.forEach(d=>d.addEventListener('click',()=>show(Number(d.dataset.nxDot))));})();
    </script>

    <section class="nx-service-strip" aria-label="{{ __('مزایای خرید') }}">
        <div class="nx-service"><span class="nx-service-icon">♢</span><div><b>{{ __('پرداخت امن') }}</b><small>{{ __('تراکنش مطمئن و شفاف') }}</small></div></div>
        <div class="nx-service"><span class="nx-service-icon">♧</span><div><b>{{ __('پشتیبانی حرفه‌ای') }}</b><small>{{ __('همیشه در کنار شما') }}</small></div></div>
        <div class="nx-service"><span class="nx-service-icon">◎</span><div><b>{{ __('حمل‌ونقل جهانی') }}</b><small>{{ __('ارسال به سراسر کشورها') }}</small></div></div>
        <div class="nx-service"><span class="nx-service-icon">✧</span><div><b>{{ __('تضمین اصالت کالا') }}</b><small>{{ __('کیفیت و بازگشت وجه') }}</small></div></div>
    </section>




    <section class="nx-home-section">
        <div class="nx-section-head"><h2>{{ __('دسته‌بندی‌های محبوب') }}</h2><a href="{{ route('catalog.index') }}">{{ __('مشاهده همه دسته‌ها') }} ←</a></div>
        @if($categories->isNotEmpty())
            <div class="nx-category-grid">
                @foreach($categories as $category)
                    <a class="nx-category" href="{{ route('catalog.index', ['category' => $category->id]) }}">
                        <strong>{{ $category->localized_name }}</strong><span class="nx-category-symbol">{{ ['💻','🎧','📱','⌚','☕','👟','🎮','🧸','📷','👜','⚽','🌿'][$loop->index % 12] }}</span>
                    </a>
                @endforeach
            </div>
        @else
            <div class="nx-empty">{{ __('دسته‌بندی‌ها پس از فعال‌سازی توسط مدیر بازار در این بخش نمایش داده می‌شوند.') }}</div>
        @endif
    </section>

    <section class="nx-home-section">
        <div class="nx-section-head"><h2>{{ __('محصولات منتخب') }}</h2><a href="{{ route('catalog.index') }}">{{ __('مشاهده همه محصولات') }} ←</a></div>
        <div class="nx-feature-layout">
            <div>
                @if($products->isNotEmpty())
                    <div class="nx-products">
                        @foreach($products->take(8) as $product)
                            <article class="nx-product">
                                <a href="{{ route('catalog.show', $product) }}">
                                    <div class="nx-product-image">
                                        @if($product->images->first())
                                            <img src="{{ asset($product->images->first()->path) }}" alt="{{ $product->images->first()->alt_text ?? $product->localized_name }}" loading="lazy">
                                        @else
                                            <span class="nx-category-symbol">◇</span>
                                        @endif
                                    </div>
                                    <div class="nx-product-info">
                                        <h3>{{ $product->localized_name }}</h3>
                                        <p>{{ $product->store->name ?? __('فروشنده بازار') }}</p>
                                        @if($product->prices->isNotEmpty())
                                            @php($featuredPrice = $product->prices->first())
                                            <div class="nx-product-price">{{ $featuredPrice->currency_code }} {{ number_format((float) $featuredPrice->amount, 2) }}
                                                @if($featuredPrice->compare_at_amount && (float) $featuredPrice->compare_at_amount > (float) $featuredPrice->amount)
                                                    <del>{{ number_format((float) $featuredPrice->compare_at_amount, 2) }}</del>
                                                    <span class="nx-discount">{{ (int) round((1 - ((float) $featuredPrice->amount / (float) $featuredPrice->compare_at_amount)) * 100) }}٪ {{ __('تخفیف') }}</span>
                                                @endif
                                            </div>
                                        @else
                                            <div class="nx-product-price">{{ __('استعلام قیمت') }}</div>
                                        @endif
                                    </div>
                                </a>
                            </article>
                        @endforeach
                    </div>
                @else
                    <div class="nx-empty">{{ __('هنوز محصول تأییدشده‌ای منتشر نشده است.') }}</div>
                @endif
            </div>
            <aside class="nx-promo-stack">
                <div class="nx-promo"><b>{{ __('فرصت‌های ویژه خرید جهانی') }}</b><a href="{{ route('catalog.index') }}">{{ __('مشاهده پیشنهادها') }} ←</a></div>
                <div class="nx-promo"><b>{{ __('فروشنده شوید و به بازار جهانی بپیوندید') }}</b><a href="{{ route('register') }}">{{ __('شروع همکاری') }} ←</a></div>
            </aside>
        </div>
    </section>

    <section class="nx-home-section">
        <div class="nx-section-head"><h2>{{ __('دسته‌بندی‌های محبوب') }}</h2><a href="{{ route('catalog.index') }}">{{ __('مشاهده همه دسته‌ها') }} ←</a></div>
        @if($categories->isNotEmpty())
            <div class="nx-category-grid">
                @foreach($categories as $category)
                    <a class="nx-category" href="{{ route('catalog.index', ['category' => $category->id]) }}">
                        <strong>{{ $category->localized_name }}</strong><span class="nx-category-symbol">{{ ['💻','🎧','📱','⌚','☕','👟','🎮','🧸','📷','👜','⚽','🌿'][$loop->index % 12] }}</span>
                    </a>
                @endforeach
            </div>
        @else
            <div class="nx-empty">{{ __('دسته‌بندی‌ها پس از فعال‌سازی توسط مدیر بازار در این بخش نمایش داده می‌شوند.') }}</div>
        @endif
    </section>

    <section class="nx-home-section">
        <div class="nx-section-head"><h2>{{ __('برندهای معتبر جهانی') }}</h2></div>
        <div class="nx-brand-row"><span>SAMSUNG</span><span></span><span>mi</span><span>ASUS</span><span>HUAWEI</span><span>SONY</span><span>DELL</span><span>LG</span></div>
    </section>


</main>
@endsection

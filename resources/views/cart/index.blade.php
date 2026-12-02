@extends('storefront.layout')

@section('title', 'سبد خرید — NEXORA GLOBAL')

@section('content')
<main class="container cart-page">
    <header class="cart-heading">
        <div><p class="product-category">NEXORA / YOUR SELECTION</p><h1>سبد خرید</h1></div>
        <a href="{{ route('catalog.index') }}" class="muted">ادامه خرید <span aria-hidden="true">←</span></a>
    </header>

    @if (session('status'))<p role="status" class="order-card">{{ session('status') }}</p>@endif
    @if ($errors->any())
        <div role="alert" class="order-card" style="border-inline-start:3px solid #b43b3b">
            <strong>لطفاً موارد زیر را بررسی کنید</strong>
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    @if($cart->items->isEmpty())
        <section class="cart-empty">
            <p class="product-category">YOUR CART IS WAITING</p>
            <h2>هنوز چیزی به سبد خرید اضافه نکرده‌اید.</h2>
            <p class="muted">محصولات منتخب فروشندگان جهانی را بررسی کنید و انتخابتان را اینجا ببینید.</p>
            <a class="button" href="{{ route('catalog.index') }}">مشاهده محصولات</a>
        </section>
    @else
        <div class="cart-layout">
            <section class="cart-lines" aria-label="اقلام سبد خرید">
                @foreach($cart->items as $item)
                    <article class="cart-line">
                        <div>
                            <p class="product-category">{{ $item->product->store?->name ?? 'NEXORA MARKETPLACE' }}</p>
                            <strong>{{ $item->product->name }}</strong>
                            @if($item->variant)
                                <div class="variant-summary">
                                    <p><strong>مدل انتخاب‌شده:</strong> {{ $item->variant->name }}</p>
                                    @if(is_array($item->variant->options))
                                        <p class="muted">@foreach($item->variant->options as $optionName => $optionValue)@if(is_scalar($optionValue)){{ is_string($optionName) ? $optionName : 'ویژگی' }}: {{ $optionValue }}@if(!$loop->last) · @endif @endif @endforeach</p>
                                    @endif
                                    @if($item->variant->sku)<small class="muted">SKU: {{ $item->variant->sku }}</small>@endif
                                </div>
                            @endif
                            <p>{{ $item->price->currency_code }} {{ number_format((float)$item->price->amount + (float)($item->variant?->price_adjustment ?? 0), 2) }} برای هر واحد</p>
                            <small class="muted">حداقل سفارش {{ $item->price->minimum_order_quantity }} · گام سفارش {{ $item->price->quantity_step }}</small>
                        </div>
                        <div>
                            <form method="post" action="{{ route('cart.items.update', $item) }}">
                                @csrf @method('put')
                                <label>تعداد
                                    <input type="number" name="quantity" min="{{ $item->price->minimum_order_quantity }}" step="{{ $item->price->quantity_step }}" value="{{ $item->quantity }}" required>
                                </label>
                                <button class="button" type="submit">به‌روزرسانی</button>
                            </form>
                            <form method="post" action="{{ route('cart.items.remove', $item) }}" style="margin-top:8px">
                                @csrf @method('delete')
                                <button class="cart-remove" type="submit">حذف از سبد</button>
                            </form>
                        </div>
                    </article>
                @endforeach
            </section>

            <aside class="cart-summary">
                <p class="product-category">ORDER OVERVIEW</p>
                <h2>خلاصه سفارش</h2>
                <div class="order-total"><span>ارز سبد خرید</span><strong>{{ $cart->currency_code }}</strong></div>
                <p>هزینه ارسال و مالیات پس از بررسی سفارش محاسبه می‌شوند. قیمت نهایی هنگام ثبت سفارش دوباره اعتبارسنجی خواهد شد.</p>
                <form method="post" action="{{ route('cart.checkout') }}">
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ $checkoutKey }}">
                    <button class="button" type="submit">ثبت سفارش و ادامه <span aria-hidden="true">←</span></button>
                </form>
                <p class="muted">پرداخت آنلاین هنوز به درگاه متصل نیست.</p>
            </aside>
        </div>
    @endif
</main>
@endsection

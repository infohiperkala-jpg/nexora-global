@extends('storefront.layout')

@section('title', 'سبد خرید — NEXORA GLOBAL')

@section('content')
<div class="container" style="padding-top:32px;max-width:980px">
    <h1>سبد خرید</h1>
    <p class="muted">ارز: {{ $cart->currency_code }}. قیمت‌ها هنگام ثبت سفارش دوباره بررسی می‌شوند.</p>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<div role="alert" style="color:#a32222"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if($cart->items->isEmpty())
        <p>سبد خرید شما خالی است. <a href="{{ route('catalog.index') }}">مشاهده محصولات</a></p>
    @else
        <div style="display:grid;gap:14px">
        @foreach($cart->items as $item)
            <article style="background:#fff;border:1px solid #e1e7ef;border-radius:12px;padding:18px;display:flex;justify-content:space-between;gap:20px;flex-wrap:wrap">
                <div>
                    <strong>{{ $item->product->name }}</strong>
                    <p class="muted">{{ $item->product->store?->name }} · {{ $item->price->currency_code }} {{ number_format((float)$item->price->amount + (float)($item->variant?->price_adjustment ?? 0), 2) }} برای هر واحد</p>
                    @if($item->variant)<p>گونه: {{ $item->variant->name }} · SKU {{ $item->variant->sku }}</p>@endif
                    <small>حداقل {{ $item->price->minimum_order_quantity }} · گام {{ $item->price->quantity_step }}</small>
                </div>
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                    <form method="post" action="{{ route('cart.items.update', $item) }}">@csrf @method('put')
                        <label>تعداد <input type="number" name="quantity" min="{{ $item->price->minimum_order_quantity }}" step="{{ $item->price->quantity_step }}" value="{{ $item->quantity }}" required style="width:100px;padding:8px"></label>
                        <button class="button" type="submit">به‌روزرسانی</button>
                    </form>
                    <form method="post" action="{{ route('cart.items.remove', $item) }}">@csrf @method('delete')<button type="submit" style="padding:9px;border:1px solid #cbd5e1;border-radius:8px;background:#fff">حذف</button></form>
                </div>
            </article>
        @endforeach
        </div>
        <div style="margin-top:24px;background:#fff;padding:20px;border-radius:12px">
            <p>هزینه ارسال و مالیات در این مرحله محاسبه نمی‌شوند.</p>
            <form method="post" action="{{ route('cart.checkout') }}">@csrf
                <input type="hidden" name="idempotency_key" value="{{ $checkoutKey }}">
                <button class="button" type="submit">ثبت سفارش (درگاه پرداخت متصل نیست)</button>
            </form>
        </div>
    @endif
</div>
@endsection

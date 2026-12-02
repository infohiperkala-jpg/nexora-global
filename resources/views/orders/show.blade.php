@extends('storefront.layout')
@section('title', 'سفارش '.$order->order_number.' — NEXORA GLOBAL')
@section('content')
<main class="container order-page">
    <header class="order-heading"><div><p class="product-category">NEXORA / ORDER DETAILS</p><h1>سفارش {{ $order->order_number }}</h1></div><span class="muted">{{ $order->created_at->format('Y-m-d H:i') }}</span></header>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    <p>وضعیت: <strong>{{ ['pending_payment'=>'در انتظار پرداخت','paid'=>'پرداخت‌شده','processing'=>'در حال پردازش','shipped'=>'ارسال‌شده','delivered'=>'تحویل‌شده','cancelled'=>'لغوشده','refunded'=>'بازپرداخت‌شده'][$order->status] ?? $order->status }}</strong> · {{ $order->created_at->format('Y-m-d H:i') }}</p>
    <div class="order-card">
        @foreach($order->items as $item)
            <div class="order-item">
                <div><strong>{{ $item->product_name }}</strong>@if($item->variant_name)
                        <div class="variant-summary"><strong>مدل انتخاب‌شده: {{ $item->variant_name }}</strong>
                            @if(is_array($item->variant_options))
                                <div class="muted">@foreach($item->variant_options as $optionName => $optionValue)@if(is_scalar($optionValue)){{ is_string($optionName) ? $optionName : 'ویژگی' }}: {{ $optionValue }}@if(!$loop->last) · @endif @endif @endforeach</div>
                            @endif
                            @if($item->sku)<small class="muted">SKU: {{ $item->sku }}</small>@endif
                        </div>
                    @endif<div class="muted">{{ $item->quantity }} × {{ $order->currency_code }} {{ number_format((float)$item->unit_price, 2) }}</div></div>
                <strong>{{ $order->currency_code }} {{ number_format((float)$item->line_total, 2) }}</strong>
            </div>
        @endforeach
        <p>جمع جزء: {{ $order->currency_code }} {{ number_format((float)$order->subtotal, 2) }}</p>
        <p>هزینه ارسال: {{ number_format((float)$order->shipping_total, 2) }} · مالیات: {{ number_format((float)$order->tax_total, 2) }}</p>
        <h2>مبلغ کل: {{ $order->currency_code }} {{ number_format((float)$order->grand_total, 2) }}</h2>
    </div>
    @if($order->fulfillments->isNotEmpty())
        <h2>مرسوله‌های فروشندگان</h2>
        @foreach($order->fulfillments as $fulfillment)
            <section class="order-card">
                <strong>{{ $fulfillment->store->name }}</strong> · {{ ['pending'=>'در انتظار','processing'=>'در حال پردازش','shipped'=>'ارسال‌شده','delivered'=>'تحویل‌شده','cancelled'=>'لغوشده'][$fulfillment->status] ?? $fulfillment->status }}
                @if($fulfillment->tracking_code)<p>{{ $fulfillment->carrier_name }} · {{ $fulfillment->tracking_code }}</p>@endif
                @if($fulfillment->delivered_at)<p>تحویل تأیید شد:{{ $fulfillment->delivered_at->format('Y-m-d H:i') }}</p>@endif
            </section>
        @endforeach
    @endif
    <h2>درخواست‌های مرجوعی</h2>
    @foreach($order->returnRequests as $returnRequest)
        <p>{{ $returnRequest->request_number }} · {{ $returnRequest->orderItem->product_name }} · {{ $returnRequest->quantity }} · {{ ['requested'=>'درخواست‌شده','under_review'=>'در حال بررسی','approved'=>'تأییدشده','rejected'=>'ردشده','item_received'=>'کالا دریافت‌شده','refund_pending'=>'در انتظار بازپرداخت','partially_refunded'=>'بازپرداخت جزئی','refunded'=>'بازپرداخت‌شده'][$returnRequest->status] ?? $returnRequest->status }}</p>
    @endforeach
    @foreach($order->items as $item)
        @if($item->store_id && $order->fulfillments->where('store_id', $item->store_id)->where('status', 'delivered')->isNotEmpty())
            <section class="order-card return-request-card">
                <strong>درخواست مرجوعی: {{ $item->product_name }}</strong>
                <form method="post" enctype="multipart/form-data" action="{{ route('orders.returns.store', $order) }}" class="return-request-form">
                    @csrf
                    <input type="hidden" name="order_item_id" value="{{ $item->id }}">
                    <label>تعداد (خریداری‌شده: {{ $item->quantity }})</label>
                    <input name="quantity" type="number" min="0.001" max="{{ $item->quantity }}" step="0.001" required>
                    <label>دلیل</label>
                    <select name="reason_code" required><option value="damaged">آسیب‌دیده</option><option value="not_as_described">مغایر با توضیحات</option><option value="wrong_item">کالای اشتباه</option><option value="missing_parts">دارای قطعات ناقص</option><option value="other">سایر</option></select>
                    <textarea name="buyer_note" maxlength="500" placeholder="توضیحات تکمیلی (اختیاری)"></textarea>
                    <label>تصاویر / فاکتور / مدارک پشتیبان</label><input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.csv,.txt">
                    <button type="submit" class="button">ثبت درخواست مرجوعی</button>
                </form>
            </section>
        @endif
    @endforeach
    <h2>سوابق وضعیت</h2>
    <ul>@foreach($order->statusHistory as $history)<li>{{ $history->created_at->format('Y-m-d H:i') }} — {{ ['pending_payment'=>'در انتظار پرداخت','paid'=>'پرداخت‌شده','processing'=>'در حال پردازش','shipped'=>'ارسال‌شده','delivered'=>'تحویل‌شده','cancelled'=>'لغوشده','refunded'=>'بازپرداخت‌شده'][$history->to_status] ?? $history->to_status }} @if($history->note) — {{ $history->note }} @endif</li>@endforeach</ul>
    @if($order->status === 'pending_payment')
        <p>پرداخت در انتظار انجام است. تا زمانی که درگاه متصل، پرداخت را تأیید نکند، پرداخت موفق محسوب نمی‌شود.</p>
        <p><a href="{{ route('payments.show', $order) }}">مشاهده روش‌های پرداخت</a></p>
        <form method="post" action="{{ route('orders.cancel', $order) }}">@csrf
            <button type="submit" class="button button-danger">لغو سفارش پرداخت‌نشده</button>
        </form>
    @endif
    <p><a href="{{ route('orders.index') }}">همه سفارش‌ها</a> · <a href="{{ route('catalog.index') }}">ادامه خرید</a></p>
</main>
@endsection

@extends('storefront.layout')
@section('title', 'سفارش '.$order->order_number.' — NEXORA GLOBAL')
@section('content')
<div class="container" style="padding-top:32px;max-width:980px">
    <h1>سفارش {{ $order->order_number }}</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    <p>وضعیت: <strong>{{ ['pending_payment'=>'در انتظار پرداخت','paid'=>'پرداخت‌شده','processing'=>'در حال پردازش','shipped'=>'ارسال‌شده','delivered'=>'تحویل‌شده','cancelled'=>'لغوشده','refunded'=>'بازپرداخت‌شده'][$order->status] ?? $order->status }}</strong> · {{ $order->created_at->format('Y-m-d H:i') }}</p>
    <div style="background:#fff;border:1px solid #e1e7ef;border-radius:12px;padding:18px">
        @foreach($order->items as $item)
            <div style="padding:12px 0;border-bottom:1px solid #e8edf2;display:flex;justify-content:space-between;gap:12px">
                <div><strong>{{ $item->product_name }}</strong>@if($item->variant_name)<div class="muted">{{ $item->variant_name }} · SKU {{ $item->sku }}</div>@endif<div class="muted">{{ $item->quantity }} × {{ $order->currency_code }} {{ number_format((float)$item->unit_price, 2) }}</div></div>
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
            <section style="background:#fff;border:1px solid #e1e7ef;border-radius:10px;padding:14px;margin:12px 0">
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
            <section style="background:#fff;border:1px solid #e1e7ef;border-radius:10px;padding:14px;margin:12px 0">
                <strong>درخواست مرجوعی: {{ $item->product_name }}</strong>
                <form method="post" enctype="multipart/form-data" action="{{ route('orders.returns.store', $order) }}" style="display:grid;gap:8px;max-width:520px;margin-top:10px">
                    @csrf
                    <input type="hidden" name="order_item_id" value="{{ $item->id }}">
                    <label>تعداد (خریداری‌شده: {{ $item->quantity }})</label>
                    <input name="quantity" type="number" min="0.001" max="{{ $item->quantity }}" step="0.001" required>
                    <label>دلیل</label>
                    <select name="reason_code" required><option value="damaged">آسیب‌دیده</option><option value="not_as_described">مغایر با توضیحات</option><option value="wrong_item">کالای اشتباه</option><option value="missing_parts">دارای قطعات ناقص</option><option value="other">سایر</option></select>
                    <textarea name="buyer_note" maxlength="500" placeholder="توضیحات تکمیلی (اختیاری)"></textarea>
                    <label>تصاویر / فاکتور / مدارک پشتیبان</label><input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.csv,.txt">
                    <button type="submit" style="padding:10px 16px;border:0;border-radius:8px;background:#2459a6;color:#fff">ثبت درخواست مرجوعی</button>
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
            <button type="submit" style="padding:10px 16px;border:0;border-radius:8px;background:#a83232;color:#fff">Cancel unpaid order</button>
        </form>
    @endif
    <p><a href="{{ route('orders.index') }}">All orders</a> · <a href="{{ route('catalog.index') }}">Continue shopping</a></p>
</div>
@endsection

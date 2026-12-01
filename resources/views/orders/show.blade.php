@extends('storefront.layout')
@section('title', 'Order '.$order->order_number.' — NEXORA GLOBAL')
@section('content')
<div class="container" style="padding-top:32px;max-width:980px">
    <h1>Order {{ $order->order_number }}</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    <p>Status: <strong>{{ str_replace('_',' ', $order->status) }}</strong> · {{ $order->created_at->format('Y-m-d H:i') }}</p>
    <div style="background:#fff;border:1px solid #e1e7ef;border-radius:12px;padding:18px">
        @foreach($order->items as $item)
            <div style="padding:12px 0;border-bottom:1px solid #e8edf2;display:flex;justify-content:space-between;gap:12px">
                <div><strong>{{ $item->product_name }}</strong><div class="muted">{{ $item->quantity }} × {{ $order->currency_code }} {{ number_format((float)$item->unit_price, 2) }}</div></div>
                <strong>{{ $order->currency_code }} {{ number_format((float)$item->line_total, 2) }}</strong>
            </div>
        @endforeach
        <p>Subtotal: {{ $order->currency_code }} {{ number_format((float)$order->subtotal, 2) }}</p>
        <p>Shipping: {{ number_format((float)$order->shipping_total, 2) }} · Tax: {{ number_format((float)$order->tax_total, 2) }}</p>
        <h2>Total: {{ $order->currency_code }} {{ number_format((float)$order->grand_total, 2) }}</h2>
    </div>
    @if($order->fulfillments->isNotEmpty())
        <h2>Seller shipments</h2>
        @foreach($order->fulfillments as $fulfillment)
            <section style="background:#fff;border:1px solid #e1e7ef;border-radius:10px;padding:14px;margin:12px 0">
                <strong>{{ $fulfillment->store->name }}</strong> · {{ str_replace('_',' ', $fulfillment->status) }}
                @if($fulfillment->tracking_code)<p>{{ $fulfillment->carrier_name }} · {{ $fulfillment->tracking_code }}</p>@endif
                @if($fulfillment->delivered_at)<p>Delivery confirmed {{ $fulfillment->delivered_at->format('Y-m-d H:i') }}</p>@endif
            </section>
        @endforeach
    @endif
    <h2>Status history</h2>
    <ul>@foreach($order->statusHistory as $history)<li>{{ $history->created_at->format('Y-m-d H:i') }} — {{ str_replace('_',' ', $history->to_status) }} @if($history->note) — {{ $history->note }} @endif</li>@endforeach</ul>
    @if($order->status === 'pending_payment')
        <p>Payment is pending. No payment is considered successful until a connected provider confirms it.</p>
        <p><a href="{{ route('payments.show', $order) }}">View payment options</a></p>
        <form method="post" action="{{ route('orders.cancel', $order) }}">@csrf
            <button type="submit" style="padding:10px 16px;border:0;border-radius:8px;background:#a83232;color:#fff">Cancel unpaid order</button>
        </form>
    @endif
    <p><a href="{{ route('orders.index') }}">All orders</a> · <a href="{{ route('catalog.index') }}">Continue shopping</a></p>
</div>
@endsection

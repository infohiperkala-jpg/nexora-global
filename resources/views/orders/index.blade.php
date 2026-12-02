@extends('storefront.layout')
@section('title', 'سفارش‌های من — NEXORA GLOBAL')
@section('content')
<main class="container orders-index-page">
    <header class="orders-index-heading"><p class="product-category">NEXORA / ACCOUNT</p><h1>سفارش‌های من</h1></header><p><a href="{{ route('account.documents.index') }}">اسناد دیجیتال من</a> · <a href="{{ route('account.tickets.index') }}">مرکز پشتیبانی</a> · <a href="{{ route('account.credit.index') }}">اعتبار و اقساط</a></p>
    @if($orders->isEmpty())<p>هنوز سفارشی ثبت نکرده‌اید.</p>@else
    <div class="orders-index-list">
        @foreach($orders as $order)
            <a class="orders-index-item" href="{{ route('orders.show', $order) }}">
                <strong>{{ $order->order_number }}</strong><span>{{ ['pending_payment'=>'در انتظار پرداخت','paid'=>'پرداخت‌شده','processing'=>'در حال پردازش','shipped'=>'ارسال‌شده','delivered'=>'تحویل‌شده','cancelled'=>'لغوشده','refunded'=>'بازپرداخت‌شده'][$order->status] ?? $order->status }}</span>
                <span>{{ $order->currency_code }} {{ number_format((float)$order->grand_total, 2) }}</span>
                <small>{{ $order->created_at->format('Y-m-d H:i') }} · {{ $order->items_count }} قلم</small>
            </a>
        @endforeach
    </div>
    {{ $orders->links() }}
    @endif
</main>
@endsection

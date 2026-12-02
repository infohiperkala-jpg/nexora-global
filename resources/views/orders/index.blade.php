@extends('storefront.layout')
@section('title', 'سفارش‌های من — NEXORA GLOBAL')
@section('content')
<div class="container" style="padding-top:32px;max-width:980px">
    <h1>سفارش‌های من</h1><p><a href="{{ route('account.documents.index') }}">اسناد دیجیتال من</a> · <a href="{{ route('account.tickets.index') }}">مرکز پشتیبانی</a> · <a href="{{ route('account.credit.index') }}">اعتبار و اقساط</a></p>
    @if($orders->isEmpty())<p>هنوز سفارشی ثبت نکرده‌اید.</p>@else
    <div style="display:grid;gap:12px">
        @foreach($orders as $order)
            <a href="{{ route('orders.show', $order) }}" style="background:#fff;border:1px solid #e1e7ef;border-radius:10px;padding:18px;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
                <strong>{{ $order->order_number }}</strong><span>{{ ['pending_payment'=>'در انتظار پرداخت','paid'=>'پرداخت‌شده','processing'=>'در حال پردازش','shipped'=>'ارسال‌شده','delivered'=>'تحویل‌شده','cancelled'=>'لغوشده','refunded'=>'بازپرداخت‌شده'][$order->status] ?? $order->status }}</span>
                <span>{{ $order->currency_code }} {{ number_format((float)$order->grand_total, 2) }}</span>
                <small>{{ $order->created_at->format('Y-m-d H:i') }} · {{ $order->items_count }} قلم</small>
            </a>
        @endforeach
    </div>
    {{ $orders->links() }}
    @endif
</div>
@endsection

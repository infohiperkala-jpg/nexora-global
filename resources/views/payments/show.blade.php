@extends('storefront.layout')
@section('title', 'پرداخت — '.$order->order_number)
@section('content')
<div class="container" style="padding-top:32px;max-width:900px">
    <h1>پرداخت سفارش {{ $order->order_number }}</h1>
    <p>مبلغ قابل پرداخت: <strong>{{ $order->currency_code }} {{ number_format((float)$order->grand_total, 2) }}</strong></p>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    @if($order->status !== 'pending_payment')
        <p>این سفارش در انتظار پرداخت نیست. وضعیت فعلی: {{ ['pending_payment'=>'در انتظار پرداخت','paid'=>'پرداخت‌شده','processing'=>'در حال پردازش','shipped'=>'ارسال‌شده','delivered'=>'تحویل‌شده','cancelled'=>'لغوشده','refunded'=>'بازپرداخت‌شده'][$order->status] ?? $order->status }}.</p>
    @elseif($methods->isEmpty())
        <section style="border:1px solid #e1e7ef;border-radius:12px;padding:20px;background:#fff">
            <h2>درگاه پرداختی متصل نشده است</h2>
            <p>تا زمانی که مدیر سیستم یک درگاه واقعی را پیکربندی و تأیید نکند، پرداخت امکان‌پذیر نیست. هیچ مبلغی دریافت نشده است.</p>
        </section>
    @else
        <section style="display:grid;gap:14px">
            @foreach($methods as $method)
                <form method="post" action="{{ route('payments.create', $order) }}" style="border:1px solid #e1e7ef;border-radius:12px;padding:18px;background:#fff">
                    @csrf
                    <strong>{{ $method->name }}</strong>
                    <input type="hidden" name="payment_method_id" value="{{ $method->id }}">
                    <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    <button class="button" type="submit" style="margin-top:12px">ادامه به پرداخت امن</button>
                </form>
            @endforeach
        </section>
    @endif
    <h2>تلاش‌های پرداخت</h2>
    @forelse($order->paymentAttempts as $attempt)
        <p>{{ $attempt->attempt_number }} · {{ ['pending'=>'در انتظار','pending_verification'=>'در انتظار تأیید','succeeded'=>'موفق','failed'=>'ناموفق','cancelled'=>'لغوشده','verified'=>'تأییدشده'][$attempt->status] ?? $attempt->status }} · {{ $attempt->currency_code }} {{ number_format((float)$attempt->amount, 2) }} · {{ $attempt->paymentMethod->name }}</p>
    @empty
        <p>هنوز تلاشی برای پرداخت انجام نشده است.</p>
    @endforelse
    <p><a href="{{ route('orders.show', $order) }}">بازگشت به سفارش</a></p>
</div>
@endsection

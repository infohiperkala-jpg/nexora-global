@extends('storefront.layout')
@section('title', 'Payment — '.$order->order_number)
@section('content')
<div class="container" style="padding-top:32px;max-width:900px">
    <h1>Pay order {{ $order->order_number }}</h1>
    <p>Amount due: <strong>{{ $order->currency_code }} {{ number_format((float)$order->grand_total, 2) }}</strong></p>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    @if($order->status !== 'pending_payment')
        <p>This order is not awaiting payment. Current status: {{ str_replace('_', ' ', $order->status) }}.</p>
    @elseif($methods->isEmpty())
        <section style="border:1px solid #e1e7ef;border-radius:12px;padding:20px;background:#fff">
            <h2>No payment provider is connected</h2>
            <p>Payment is unavailable until an administrator configures and verifies a real provider integration. No payment has been collected.</p>
        </section>
    @else
        <section style="display:grid;gap:14px">
            @foreach($methods as $method)
                <form method="post" action="{{ route('payments.create', $order) }}" style="border:1px solid #e1e7ef;border-radius:12px;padding:18px;background:#fff">
                    @csrf
                    <strong>{{ $method->name }}</strong>
                    <input type="hidden" name="payment_method_id" value="{{ $method->id }}">
                    <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    <button class="button" type="submit" style="margin-top:12px">Continue to secure payment</button>
                </form>
            @endforeach
        </section>
    @endif
    <h2>Payment attempts</h2>
    @forelse($order->paymentAttempts as $attempt)
        <p>{{ $attempt->attempt_number }} · {{ str_replace('_', ' ', $attempt->status) }} · {{ $attempt->currency_code }} {{ number_format((float)$attempt->amount, 2) }} · {{ $attempt->paymentMethod->name }}</p>
    @empty
        <p>No payment attempts yet.</p>
    @endforelse
    <p><a href="{{ route('orders.show', $order) }}">Back to order</a></p>
</div>
@endsection

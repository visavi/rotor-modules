@extends('layout')

@section('title', __('payment::payments.order_status'))

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            @if ($order->type === \Modules\Payment\Models\Order::TYPE_BALANCE)
                <li class="breadcrumb-item"><a href="/payments/balance">{{ __('payment::payments.balance.title') }}</a></li>
            @elseif (in_array($order->type, \Modules\Payment\Models\Order::APPEARANCE_TYPES, true))
                <li class="breadcrumb-item"><a href="/settings#tab-appearance">{{ __('payment::payments.appearance.title') }}</a></li>
            @else
                <li class="breadcrumb-item"><a href="/payments/advert">{{ __('payment::payments.paid_adverts.create_advert') }}</a></li>
            @endif
            <li class="breadcrumb-item active">{{ __('payment::payments.order_status') }}</li>
        </ol>
    </nav>
@stop

@section('content')
    @php $statusMessage = $order->statusMessage(); @endphp

    <div class="section my-3 shadow">
        <div class="row justify-content-center">
            <div class="col-md-8 text-center">
                <h1 class="mb-4 {{ $statusMessage['style'] }}">{{ $statusMessage['title'] }}</h1>
                <p class="mb-4">{{ $statusMessage['message'] }}</p>
                <p class="mb-2">{{ __('payment::payments.order_number') }}: {{ $order->id }}</p>
                <p class="mb-2">{{ __('payment::payments.order_status') }}: {{ $order->statusName() }}</p>
                <p class="fs-4">{{ __('payment::payments.order_amount') }}: <strong>{{ $order->amount }} {{ $order->currency }}</strong></p>

                @if ($order->isPayable())
                    <a class="btn btn-primary" href="{{ $order->payment_url }}" rel="nofollow">{{ __('payment::payments.paid_adverts.continue_payment') }}</a>
                @endif
            </div>
        </div>
    </div>
@stop

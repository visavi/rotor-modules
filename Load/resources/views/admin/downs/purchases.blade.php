@extends('layout')

@section('title', __('load::loads.purchases'))

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.index') }}">{{ __('index.panel') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.loads.index') }}">{{ __('load::loads.loads') }}</a></li>
            <li class="breadcrumb-item active">{{ __('load::loads.purchases') }}</li>
        </ol>
    </nav>
@stop

@section('content')
    @if ($purchases->isNotEmpty())
        @foreach ($purchases as $purchase)
            <div class="section mb-3 shadow">
                <div class="section-title">
                    <i class="fa fa-file"></i>
                    @if ($purchase->down)
                        <a href="{{ route('downs.view', ['id' => $purchase->down_id]) }}">{{ $purchase->down->title }}</a>
                    @else
                        {{ __('load::loads.purchase_down_deleted', ['id' => $purchase->down_id]) }}
                    @endif
                </div>

                <div class="section-body border-top">
                    {{ __('load::loads.purchase_buyer') }}: {{ $purchase->user->getProfile() }}
                    <small class="section-date text-muted fst-italic">{{ dateFixed($purchase->created_at) }}</small><br>
                    {{ __('main.author') }}: {{ $purchase->author->getProfile() }}<br>
                    {{ __('load::loads.purchase_paid') }}: {{ plural($purchase->price, setting('moneyname')) }}<br>
                    {{ __('load::loads.purchase_income') }}: {{ plural($purchase->income, setting('moneyname')) }}
                </div>
            </div>
        @endforeach

        {{ $purchases->links() }}

        <div class="mb-3">
            {{ __('main.total') }}: <b>{{ $purchases->total() }}</b>
        </div>
    @else
        {{ showError(__('load::loads.empty_purchases')) }}
    @endif
@stop

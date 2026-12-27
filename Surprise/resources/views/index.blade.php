@extends('layout')

@section('title', __('surprise::surprise.summary_title', ['year' => $year]))

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item active">{{ __('surprise::surprise.summary_title', ['year' => $year]) }}</li>
        </ol>
    </nav>
@stop

@section('content')
    @unless ($isOpen)
        <div class="alert alert-info">{{ __('surprise::surprise.preview', ['date' => \Modules\Surprise\Support\Season::date('surprise_from')]) }}</div>
    @endunless

    <div class="section mb-3 shadow text-center">
        <div class="text-muted">
            {{ $age ? __('surprise::surprise.years', ['years' => plural($age, __('surprise::surprise.years_forms'))]) : __('surprise::surprise.first_year') }}
        </div>
        <div class="small text-muted mt-3">{{ __('surprise::surprise.rank_title') }}</div>
        <div class="fs-2 fw-bold"><i class="fa-solid fa-award text-warning"></i> {{ __('surprise::surprise.ranks.' . $summary['rank']) }}</div>
        @if ($summary['place'])
            <div>{{ __('surprise::surprise.place', ['percent' => $summary['place']]) }}</div>
        @endif
        @unless ($summary['total'])
            <div>{{ __('surprise::surprise.empty') }}</div>
        @endunless
    </div>

    @php($numbers = array_filter([
        'records'        => $summary['total'],
        'days'           => $summary['days'],
        'likes'          => $summary['likes'],
        'gifts_received' => $summary['gifts_received'],
        'gifts_sent'     => $summary['gifts_sent'],
    ]))
    @if ($numbers)
        <div class="row row-cols-2 row-cols-md-3 g-3 mb-3">
            @foreach ($numbers as $key => $number)
                <div class="col">
                    <div class="section h-100 m-0 shadow text-center">
                        <div class="fs-2 fw-bold">{{ $number }}</div>
                        <div class="small text-muted">{{ __('surprise::surprise.' . $key) }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @if ($summary['month'] || $summary['daytime'])
        <div class="row row-cols-1 row-cols-md-2 g-3 mb-3">
            <div class="col">
                <div class="section h-100 m-0 shadow text-center">
                    <div class="fs-4 fw-bold"><i class="fa-regular fa-calendar text-primary"></i> {{ __('surprise::surprise.months.' . $summary['month']) }}</div>
                    <div class="small text-muted">{{ __('surprise::surprise.month') }}</div>
                </div>
            </div>
            <div class="col">
                <div class="section h-100 m-0 shadow text-center">
                    <div class="fs-4 fw-bold"><i class="fa-regular fa-clock text-primary"></i> {{ __('surprise::surprise.daytimes.' . $summary['daytime']) }}</div>
                    <div class="small text-muted">{{ __('surprise::surprise.daytime_percent', ['percent' => $summary['daytime_percent']]) }}</div>
                </div>
            </div>
        </div>
    @endif

    @if ($summary['best'])
        <div class="section mb-3 shadow">
            <div class="small text-muted">{{ __('surprise::surprise.best') }}</div>
            <a class="fw-bold text-break" href="{{ $summary['best']['url'] }}">{{ $summary['best']['title'] }}</a>
            <div class="small">{{ __('surprise::surprise.best_rating') }}: +{{ $summary['best']['rating'] }}</div>
        </div>
    @endif

    @if ($summary['counts'])
        <div class="section mb-3 shadow">
            <div class="small text-muted mb-2">{{ __('surprise::surprise.counts_title') }}</div>
            @foreach ($summary['counts'] as $type => $count)
                <div class="d-flex justify-content-between border-bottom py-1">
                    <span>{{ __('surprise::surprise.types.' . $type) }}</span>
                    <b>{{ $count }}</b>
                </div>
            @endforeach
        </div>
    @endif

    @if ($isOpen)
        <div class="section mb-3 shadow text-center">
            <div class="fs-1 text-danger"><i class="fa-solid fa-gift"></i></div>
            @if ($surprise)
                @if ($surprise->gift)
                    <div class="fs-2 fw-bold">{{ plural($surprise->gift['money'], setting('moneyname')) }}</div>
                    @if ($surprise->gift['point'])
                        <div class="fs-4 fw-bold">{{ plural($surprise->gift['point'], setting('scorename')) }}</div>
                    @endif
                    <div class="fs-4 fw-bold mb-2">{{ __('surprise::surprise.gift_rating', ['rating' => $surprise->gift['rating']]) }}</div>
                @endif
                <div class="fw-bold">{{ __('surprise::surprise.gift_received') }} {{ \Modules\Surprise\Support\Season::greeting() }}</div>
            @else
                <div class="fw-bold">{{ __('surprise::surprise.gift_title') }}</div>
                <p>{{ __('surprise::surprise.gift_text') }}</p>
                <form action="{{ route('surprise.store') }}" method="post">
                    @csrf
                    <button class="btn btn-danger btn-lg">{{ __('surprise::surprise.take') }}</button>
                </form>
            @endif
        </div>
    @endif
@stop

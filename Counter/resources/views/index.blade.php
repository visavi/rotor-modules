@extends('layout')

@section('title', __('counter::counters.statistics'))

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item active">{{ __('counter::counters.statistics') }}</li>
        </ol>
    </nav>
@stop

@section('content')
    <div class="row mb-3">
        <div class="col-md-6 col-12">
            {{ __('counter::counters.users_total') }}: <b>{{ ($online[2]) }}</b><br>
            {{ __('counter::counters.authorized_total') }}: <b>{{ $online[0] }}</b><br>
            {{ __('counter::counters.guest_total') }}: <b>{{ $online[1] }}</b><br><br>

            {{ __('counter::counters.hosts_total') }}: <b>{{ $count['allhosts'] }}</b><br>
            {{ __('counter::counters.hits_total') }}: <b>{{ $count['allhits'] }}</b><br>
        </div>

        <div class="col-md-6 col-12">
            {{ __('counter::counters.hosts_hour') }}: <b>{{ $count['hosts24'] }}</b><br>
            {{ __('counter::counters.hits_hour') }}: <b>{{ $count['hits24'] }}</b><br><br>

            {{ __('counter::counters.hosts_day') }}: <b>{{ $count['dayhosts'] }}</b><br>
            {{ __('counter::counters.hits_day') }}: <b>{{ $count['dayhits'] }}</b><br><br>
        </div>
    </div>

    <h3>{{ __('counter::counters.dynamics_day') }}</h3>
    <span class="badge rounded-pill bg-primary">{{ __('counter::counters.hosts') }}</span>
    <span class="badge rounded-pill bg-warning">{{ __('counter::counters.hits') }}</span>

    <div class="ct-chart24 ct-perfect-fourth" dir="ltr"></div>

    <h3>{{ __('counter::counters.dynamics_month') }}</h3>
    <span class="badge rounded-pill bg-primary">{{ __('counter::counters.hosts') }}</span>
    <span class="badge rounded-pill bg-warning">{{ __('counter::counters.hits') }}</span>
    <div class="ct-chart31 ct-perfect-fourth" dir="ltr"></div>
@stop

@push('styles')
    <link rel="stylesheet" href="{{ asset('/assets/modules/counters/chartist/chartist.css') }}">
    <style>
        .ct-label{
            color: var(--bs-body-color);
        }

        .ct-series-a .ct-line,
        .ct-series-a .ct-point {
            stroke: #007bff;
        }

        .ct-series-b .ct-line,
        .ct-series-b .ct-point {
            stroke: #ffc107;
        }

        .ct-labels .ct-horizontal {
            white-space: nowrap;
        }
    </style>
@endpush

@push('scripts')
    <script src="{{ asset('/assets/modules/counters/chartist/chartist.js') }}"></script>
    <script type="module">
        new Chartist.LineChart('.ct-chart24', {
            onlyInteger: true,
            labels: @json($counts24['labels']),
            series: [
                @json($counts24['hits']),
                @json($counts24['hosts'])
            ]
        }, {
            reverseData: true,
            fullWidth: true,
            chartPadding: {
                right: 35
            },
            axisY: {
                onlyInteger: true,
                offset: 35
            },
            axisX: {
                labelInterpolationFnc: function (value, index) {
                    return index % 3 === 0 ? value : null;
                }
            }
        });

        new Chartist.LineChart('.ct-chart31', {
            onlyInteger: true,
            labels: @json($counts31['labels']),
            series: [
                @json($counts31['hits']),
                @json($counts31['hosts'])
            ]
        }, {
            reverseData: true,
            fullWidth: true,
            chartPadding: {
                right: 35
            },
            axisY: {
                onlyInteger: true,
                offset: 35,
                labelInterpolationFnc: function(value) {
                    return (value > 1000) ? (value / 1000) + 'k' : value;
                }
            },
            axisX: {
                labelInterpolationFnc: function (value, index) {
                    return index % 5 === 0 ? value : null;
                }
            }
        }, [
            ['screen and (min-width: 640px)', {
                axisX: {
                    labelInterpolationFnc: function(value, index) {
                        return index % 3 === 0 ? value : null;
                    }
                }
            }]
        ]);
    </script>
@endpush

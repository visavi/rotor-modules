<?php
$trend = static function ($currency) {
    if ($currency['Value'] > $currency['Previous']) {
        return ' <i class="fas fa-caret-up text-success"></i>';
    }
    if ($currency['Value'] < $currency['Previous']) {
        return ' <i class="fas fa-caret-down text-danger"></i>';
    }

    return '';
};
?>

@if ($courses)
    <b>{{ __('currency::currency.title') }}</b> ({{ date('d.m.Y', strtotime($courses['Date'])) }})<br>
    @foreach (array_intersect_key($courses['Valute'], array_flip(['USD', 'EUR', 'UAH'])) as $code => $valute)
        <b>{{ $valute['Nominal'] }} {{ $code }}</b> - {{ $valute['Value'] }}{!! $trend($valute) !!}
        <br>
    @endforeach
@else
    {{ showError(__('currency::currency.error')) }}
@endif

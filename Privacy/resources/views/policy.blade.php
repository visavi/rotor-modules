@extends('layout')

@section('title', __('privacy::privacy.policy_title'))

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item active">{{ __('privacy::privacy.policy_title') }}</li>
        </ol>
    </nav>
@stop

@section('content')
    <div class="section mb-3 shadow">
        <div class="section-body section-message">{{ renderHtml($policy->text) }}</div>
    </div>

    <div class="text-muted fst-italic mb-3">
        {{ __('privacy::privacy.policy_date', ['date' => dateFixed($policy->created_at, 'd.m.Y', true)]) }}
    </div>

    <p><a href="{{ route('privacy.index') }}">{{ __('privacy::privacy.title') }}</a></p>
@stop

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

    <p>
        {{-- Открывает плашку снова: ответ можно изменить только здесь --}}
        @if (\Modules\Privacy\Support\CookieBanner::hasChoice())
            <a href="#" role="button" data-cookie-settings><i class="fas fa-cookie-bite fa-fw"></i> {{ __('privacy::privacy.cookie_settings') }}</a><br>
        @endif
        <a href="{{ route('privacy.index') }}"><i class="fas fa-file-signature fa-fw"></i> {{ __('privacy::privacy.title') }}</a>
    </p>
@stop

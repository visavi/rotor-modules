@extends('layout')

@section('title', __('privacy::privacy.cookie_title'))

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.index') }}">{{ __('index.panel') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('privacy.admin.index') }}">{{ __('privacy::privacy.admin_title') }}</a></li>
            <li class="breadcrumb-item active">{{ __('privacy::privacy.tab_cookies') }}</li>
        </ol>
    </nav>
@stop

@section('content')
    @include('privacy::admin/_tabs', ['active' => 'cookies'])

    <div class="alert alert-info">
        {{ __('privacy::privacy.cookie_hint') }}
    </div>

    <div class="section-form mb-3 shadow">
        <form action="{{ route('privacy.admin.cookies') }}" method="post">
            @csrf
            <div class="mb-3{{ hasError('sets.privacy_cookie_mode') }}">
                @foreach (\Modules\Privacy\Support\CookieBanner::MODES as $mode)
                    <div class="form-check mb-2">
                        <input type="radio" class="form-check-input" id="mode_{{ $mode }}" name="sets[privacy_cookie_mode]" value="{{ $mode }}" @checked(old('sets.privacy_cookie_mode', $settings['privacy_cookie_mode'] ?? 'off') === $mode)>
                        <label class="form-check-label" for="mode_{{ $mode }}">{{ __('privacy::privacy.cookie_mode_' . $mode) }}</label>
                        <div class="form-text mt-0">{{ __('privacy::privacy.cookie_mode_' . $mode . '_help') }}</div>
                    </div>
                @endforeach
                <div class="invalid-feedback d-block">{{ textError('sets.privacy_cookie_mode') }}</div>
            </div>

            <div class="mb-3{{ hasError('sets.privacy_cookie_text') }}">
                <label for="cookie_text" class="form-label">{{ __('privacy::privacy.cookie_text_label') }}:</label>
                <textarea class="form-control" id="cookie_text" name="sets[privacy_cookie_text]" rows="3" maxlength="255">{{ old('sets.privacy_cookie_text', \Modules\Privacy\Support\CookieBanner::text()) }}</textarea>
                <div class="form-text">{{ __('privacy::privacy.cookie_text_help') }}</div>
                <div class="invalid-feedback">{{ textError('sets.privacy_cookie_text') }}</div>
            </div>

            <button class="btn btn-primary">{{ __('main.save') }}</button>
        </form>
    </div>

    <div class="section mb-3 shadow">
        <h2 class="h5">{{ __('privacy::privacy.cookie_code_title') }}</h2>
        <p>{{ __('privacy::privacy.cookie_code_help') }}</p>
        <pre class="code"><code>&lt;template data-cookie-consent&gt;
    {{ __('privacy::privacy.cookie_code_example') }}
&lt;/template&gt;</code></pre>
        <ul class="list-unstyled form-text mb-0">
            <li>{{ __('privacy::privacy.cookie_code_unwrapped') }}</li>
            <li>{{ __('privacy::privacy.cookie_code_editor') }}</li>
            <li>{{ __('privacy::privacy.cookie_code_disabled') }}</li>
        </ul>
    </div>
@stop

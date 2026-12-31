@extends('admin/settings/layout')

@section('title', __('new_year::new_year.settings'))

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.index') }}">{{ __('index.panel') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.modules.index') }}">{{ __('index.modules') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.modules.module', ['module' => 'new-year']) }}">{{ __('admin.modules.module') }} {{ __('new_year::new_year.title') }}</a></li>
            <li class="breadcrumb-item active">{{ __('new_year::new_year.settings') }}</li>
        </ol>
    </nav>
@stop

@section('header')
    <h1>{{ __('new_year::new_year.settings') }}</h1>
@stop

@section('settings')
    <form method="post" action="{{ route('new-year.settings.update') }}">
        @csrf
        <div class="row">
            @foreach (['from', 'to'] as $name)
                <div class="col-sm-6 mb-3{{ hasError('sets.new_year_' . $name) }}">
                    <label for="new_year_{{ $name }}" class="form-label">{{ __('new_year::new_year.' . $name) }}:</label>
                    <input type="text" class="form-control" id="new_year_{{ $name }}" name="sets[new_year_{{ $name }}]" maxlength="5" pattern="\d{2}\.\d{2}" placeholder="{{ __('new_year::new_year.date_format') }}" value="{{ old('sets.new_year_' . $name, $settings['new_year_' . $name] ?? '') }}" required>
                    <div class="invalid-feedback">{{ textError('sets.new_year_' . $name) }}</div>
                </div>
            @endforeach
        </div>
        <p class="form-text mt-0 mb-3">{{ __('new_year::new_year.dates_help') }}</p>

        @foreach (\Modules\NewYear\Support\NewYear::EFFECTS as $effect)
            <div class="form-check form-switch mb-3">
                <input type="hidden" value="0" name="sets[new_year_{{ $effect }}]">
                <input type="checkbox" role="switch" class="form-check-input" value="1" name="sets[new_year_{{ $effect }}]" id="new_year_{{ $effect }}"{{ old('sets.new_year_' . $effect, $settings['new_year_' . $effect] ?? 0) ? ' checked' : '' }}>
                <label for="new_year_{{ $effect }}" class="form-check-label">{{ __('new_year::new_year.effect_' . $effect) }}</label>
                <div class="form-text">{{ __('new_year::new_year.effect_' . $effect . '_help') }}</div>
            </div>
        @endforeach

        <button class="btn btn-primary">{{ __('main.save') }}</button>
    </form>
@stop

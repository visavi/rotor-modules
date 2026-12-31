@extends('admin/settings/layout')

@section('title', __('surprise::surprise.settings'))

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.index') }}">{{ __('index.panel') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.modules.index') }}">{{ __('index.modules') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.modules.module', ['module' => 'surprise']) }}">{{ __('admin.modules.module') }} {{ __('surprise::surprise.title') }}</a></li>
            <li class="breadcrumb-item active">{{ __('surprise::surprise.settings') }}</li>
        </ol>
    </nav>
@stop

@section('header')
    <h1>{{ __('surprise::surprise.settings') }}</h1>
@stop

@section('settings')
    <form method="post" action="{{ route('surprise.settings.update') }}">
        @csrf
        <div class="row">
            @foreach (['from', 'to'] as $name)
                <div class="col-sm-6 mb-3{{ hasError('sets.surprise_' . $name) }}">
                    <label for="surprise_{{ $name }}" class="form-label">{{ __('surprise::surprise.' . $name) }}:</label>
                    <input type="text" class="form-control" id="surprise_{{ $name }}" name="sets[surprise_{{ $name }}]" maxlength="5" pattern="\d{2}\.\d{2}" placeholder="{{ __('surprise::surprise.date_format') }}" value="{{ old('sets.surprise_' . $name, $settings['surprise_' . $name] ?? '') }}" required>
                    <div class="invalid-feedback">{{ textError('sets.surprise_' . $name) }}</div>
                </div>
            @endforeach
        </div>
        <p class="form-text mt-0 mb-3">{{ __('surprise::surprise.dates_help') }}</p>

        <button class="btn btn-primary">{{ __('main.save') }}</button>
    </form>
@stop

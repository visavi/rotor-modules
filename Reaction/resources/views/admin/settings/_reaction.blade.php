@extends('admin/settings/layout')

@section('title', __('reaction::reaction.settings'))

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.index') }}">{{ __('index.panel') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.modules.index') }}">{{ __('index.modules') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.modules.module', ['module' => 'reaction']) }}">{{ __('admin.modules.module') }} {{ __('reaction::reaction.title') }}</a></li>
            <li class="breadcrumb-item active">{{ __('reaction::reaction.settings') }}</li>
        </ol>
    </nav>
@stop

@section('header')
    <h1>{{ __('reaction::reaction.settings') }}</h1>
@stop

@section('settings')
    <form method="post" action="{{ route('reaction.settings.update') }}">
        @csrf
        <div class="mb-3{{ hasError('sets.reaction_author_percent') }}">
            <label for="reaction_author_percent" class="form-label">{{ __('reaction::reaction.author_percent') }}:</label>
            <input type="number" class="form-control" id="reaction_author_percent" name="sets[reaction_author_percent]" min="0" max="100" value="{{ old('sets.reaction_author_percent', $settings['reaction_author_percent'] ?? 50) }}" required>
            <div class="invalid-feedback">{{ textError('sets.reaction_author_percent') }}</div>
            <div class="form-text">{{ __('reaction::reaction.author_percent_hint') }}</div>
        </div>

        <button class="btn btn-primary">{{ __('main.save') }}</button>
    </form>
@stop

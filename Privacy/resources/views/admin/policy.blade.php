@extends('layout')

@section('title', __('privacy::privacy.policy_title'))

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.index') }}">{{ __('index.panel') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('privacy.admin.index') }}">{{ __('privacy::privacy.admin_title') }}</a></li>
            <li class="breadcrumb-item active">{{ __('privacy::privacy.tab_policy') }}</li>
        </ol>
    </nav>
@stop

@section('content')
    @include('privacy::admin/_tabs', ['active' => 'policy'])

    <div class="alert alert-info">
        {{ __('privacy::privacy.policy_hint') }}
    </div>

    <div class="section-form mb-3 shadow">
        <form action="{{ route('privacy.admin.policy') }}" method="post">
            @csrf
            <div class="mb-3{{ hasError('text') }}">
                <label for="text" class="form-label">
                    {{ __('privacy::privacy.policy_date', ['date' => dateFixed($policy->created_at, 'd.m.Y', true)]) }}:
                </label>
                {{-- Текст как сохранён: фильтры вывода не должны попасть в базу --}}
                <textarea class="form-control tiptap" id="text" rows="25" name="text" required>{{ old('text', $policy->rawText()) }}</textarea>
                <div class="invalid-feedback">{{ textError('text') }}</div>
            </div>

            <button class="btn btn-primary">{{ __('main.save') }}</button>
            <a class="btn btn-link" href="{{ route('privacy.policy') }}" target="_blank">{{ __('privacy::privacy.view_policy') }}</a>
        </form>
    </div>
@stop

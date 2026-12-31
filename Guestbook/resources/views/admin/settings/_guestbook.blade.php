@extends('admin/settings/layout')

@section('title', __('guestbook::guestbook.settings'))

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.index') }}">{{ __('index.panel') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.modules.index') }}">{{ __('index.modules') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.modules.module', ['module' => 'guestbook']) }}">{{ __('admin.modules.module') }} {{ __('guestbook::guestbook.guestbook') }}</a></li>
            <li class="breadcrumb-item active">{{ __('guestbook::guestbook.settings') }}</li>
        </ol>
    </nav>
@stop

@section('header')
    <h1>{{ __('guestbook::guestbook.settings') }}</h1>
@stop

@section('settings')
    <form method="post" action="{{ route('guestbook.settings.update') }}">
        @csrf
        <div class="form-check form-switch mb-3">
            <input type="hidden" value="0" name="sets[bookadds]">
            <input type="checkbox" role="switch" class="form-check-input" value="1" name="sets[bookadds]" id="bookadds"{{ old('sets.bookadds', $settings['bookadds']) ? ' checked' : '' }}>
            <label class="form-check-label" for="bookadds">{{ __('guestbook::guestbook.guestbook_guests_allow') }}</label>
        </div>

        <div class="form-check form-switch mb-3">
            <input type="hidden" value="0" name="sets[guest_moderation]">
            <input type="checkbox" role="switch" class="form-check-input" value="1" name="sets[guest_moderation]" id="guest_moderation"{{ old('sets.guest_moderation', $settings['guest_moderation']) ? ' checked' : '' }}>
            <label class="form-check-label" for="guest_moderation">{{ __('guestbook::guestbook.guestbook_moderation') }}</label>
        </div>

        <div class="mb-3{{ hasError('sets.bookpost') }}">
            <label for="bookpost" class="form-label">{{ __('guestbook::guestbook.guestbook_per_page') }}:</label>
            <input type="number" class="form-control" id="bookpost" name="sets[bookpost]" maxlength="2" value="{{ old('sets.bookpost', $settings['bookpost']) }}" required>
            <div class="invalid-feedback">{{ textError('sets.bookpost') }}</div>
        </div>

        <div class="mb-3{{ hasError('sets.guestbook_point') }}">
            <label for="guestbook_point" class="form-label">{{ __('guestbook::guestbook.guestbook_point') }}:</label>
            <input type="number" class="form-control" id="guestbook_point" name="sets[guestbook_point]" maxlength="2" value="{{ old('sets.guestbook_point', $settings['guestbook_point']) }}" required>
            <div class="invalid-feedback">{{ textError('sets.guestbook_point') }}</div>
        </div>

        <div class="mb-3{{ hasError('sets.guestbook_money') }}">
            <label for="guestbook_money" class="form-label">{{ __('guestbook::guestbook.guestbook_money') }}:</label>
            <input type="number" class="form-control" id="guestbook_money" name="sets[guestbook_money]" maxlength="2" value="{{ old('sets.guestbook_money', $settings['guestbook_money']) }}" required>
            <div class="invalid-feedback">{{ textError('sets.guestbook_money') }}</div>
        </div>

        <div class="mb-3">
            <label for="guestbook_text_min" class="form-label">{{ __('guestbook::guestbook.guestbook_text_length') }}:</label>
            <div class="d-flex gap-2">
                <input type="number" class="form-control{{ hasError('sets.guestbook_text_min') }}" id="guestbook_text_min" name="sets[guestbook_text_min]" value="{{ old('sets.guestbook_text_min', $settings['guestbook_text_min']) }}" placeholder="{{ __('main.min') }}" required>
                <input type="number" class="form-control{{ hasError('sets.guestbook_text_max') }}" name="sets[guestbook_text_max]" value="{{ old('sets.guestbook_text_max', $settings['guestbook_text_max']) }}" placeholder="{{ __('main.max') }}" required>
            </div>
            <div class="invalid-feedback d-block">
                <div>{{ textError('sets.guestbook_text_min') }}</div>
                <div>{{ textError('sets.guestbook_text_max') }}</div>
            </div>
        </div>

        <button class="btn btn-primary">{{ __('main.save') }}</button>
    </form>
@stop

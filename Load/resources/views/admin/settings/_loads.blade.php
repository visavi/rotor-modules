@extends('admin/settings/layout')

@section('title', __('load::loads.settings'))

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.index') }}">{{ __('index.panel') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.modules.index') }}">{{ __('index.modules') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.modules.module', ['module' => 'load']) }}">{{ __('admin.modules.module') }} {{ __('load::loads.loads') }}</a></li>
            <li class="breadcrumb-item active">{{ __('load::loads.settings') }}</li>
        </ol>
    </nav>
@stop

@section('header')
    <h1>{{ __('load::loads.settings') }}</h1>
@stop

@section('settings')
<form method="post" action="{{ route('load.settings.update') }}">
    @csrf
    <div class="mb-3{{ hasError('sets.downlist') }}">
        <label for="downlist" class="form-label">{{ __('load::loads.loads_per_page') }}:</label>
        <input type="number" class="form-control" id="downlist" name="sets[downlist]" maxlength="2" value="{{ old('sets.downlist', $settings['downlist']) }}" required>
        <div class="invalid-feedback">{{ textError('sets.downlist') }}</div>
    </div>

    <div class="form-check form-switch mb-3">
        <input type="hidden" value="0" name="sets[downupload]">
        <input type="checkbox" role="switch" class="form-check-input" value="1" name="sets[downupload]" id="downupload"{{ old('sets.downupload', $settings['downupload']) ? ' checked' : '' }}>
        <label for="downupload" class="form-check-label">{{ __('load::loads.loads_files_allow') }}</label>
    </div>

    <div class="form-check form-switch mb-3">
        <input type="hidden" value="0" name="sets[down_moderation]">
        <input type="checkbox" role="switch" class="form-check-input" value="1" name="sets[down_moderation]" id="down_moderation"{{ old('sets.down_moderation', $settings['down_moderation']) ? ' checked' : '' }}>
        <label for="down_moderation" class="form-check-label">{{ __('load::loads.moderation_enable') }}</label>
        <div class="form-text">{{ __('load::loads.moderation_hint') }}</div>
    </div>

    <div class="form-check form-switch mb-3">
        <input type="hidden" value="0" name="sets[down_guest_download]">
        <input type="checkbox" role="switch" class="form-check-input" value="1" name="sets[down_guest_download]" id="down_guest_download"{{ old('sets.down_guest_download', $settings['down_guest_download']) ? ' checked' : '' }}>
        <label for="down_guest_download" class="form-check-label">{{ __('load::loads.loads_guests_download_allow') }}</label>
    </div>

    <div class="form-check form-switch mb-3">
        <input type="hidden" value="0" name="sets[down_allow_links]">
        <input type="checkbox" role="switch" class="form-check-input" value="1" name="sets[down_allow_links]" id="down_allow_links"{{ old('sets.down_allow_links', $settings['down_allow_links']) ? ' checked' : '' }}>
        <label for="down_allow_links" class="form-check-label">{{ __('load::loads.down_allow_links') }}</label>
    </div>

    <div class="form-check form-switch mb-3">
        <input type="hidden" value="0" name="sets[down_paid]">
        <input type="checkbox" role="switch" class="form-check-input" value="1" name="sets[down_paid]" id="down_paid"{{ old('sets.down_paid', $settings['down_paid']) ? ' checked' : '' }}>
        <label for="down_paid" class="form-check-label">{{ __('load::loads.down_paid') }}</label>
        <div class="form-text">{{ __('load::loads.down_paid_hint') }}</div>
    </div>

    <div class="mb-3{{ hasError('sets.down_paid_fee') }}">
        <label for="down_paid_fee" class="form-label">{{ __('load::loads.down_paid_fee') }}:</label>
        <input type="number" class="form-control" id="down_paid_fee" name="sets[down_paid_fee]" min="0" max="100" value="{{ old('sets.down_paid_fee', $settings['down_paid_fee']) }}" required>
        <div class="invalid-feedback">{{ textError('sets.down_paid_fee') }}</div>
    </div>

    <div class="mb-3{{ hasError('sets.down_price_max') }}">
        <label for="down_price_max" class="form-label">{{ __('load::loads.down_price_max') }}:</label>
        <input type="number" class="form-control" id="down_price_max" name="sets[down_price_max]" min="1" max="1000000000" value="{{ old('sets.down_price_max', $settings['down_price_max']) }}" required>
        <div class="invalid-feedback">{{ textError('sets.down_price_max') }}</div>
    </div>

    <div class="mb-3{{ hasError('sets.down_point') }}">
        <label for="down_point" class="form-label">{{ __('load::loads.down_point') }}:</label>
        <input type="number" class="form-control" id="down_point" name="sets[down_point]" maxlength="2" value="{{ old('sets.down_point', $settings['down_point']) }}" required>
        <div class="invalid-feedback">{{ textError('sets.down_point') }}</div>
    </div>

    <div class="mb-3{{ hasError('sets.down_money') }}">
        <label for="down_money" class="form-label">{{ __('load::loads.down_money') }}:</label>
        <input type="number" class="form-control" id="down_money" name="sets[down_money]" maxlength="2" value="{{ old('sets.down_money', $settings['down_money']) }}" required>
        <div class="invalid-feedback">{{ textError('sets.down_money') }}</div>
    </div>

    <div class="mb-3">
        <label for="down_title_min" class="form-label">{{ __('load::loads.loads_title_length') }}:</label>
        <div class="d-flex gap-2">
            <input type="number" class="form-control{{ hasError('sets.down_title_min') }}" id="down_title_min" name="sets[down_title_min]" value="{{ old('sets.down_title_min', $settings['down_title_min']) }}" placeholder="{{ __('main.min') }}" required>
            <input type="number" class="form-control{{ hasError('sets.down_title_max') }}" name="sets[down_title_max]" value="{{ old('sets.down_title_max', $settings['down_title_max']) }}" placeholder="{{ __('main.max') }}" required>
        </div>
        <div class="invalid-feedback d-block">
            <div>{{ textError('sets.down_title_min') }}</div>
            <div>{{ textError('sets.down_title_max') }}</div>
        </div>
    </div>

    <div class="mb-3">
        <label for="down_text_min" class="form-label">{{ __('load::loads.loads_text_length') }}:</label>
        <div class="d-flex gap-2">
            <input type="number" class="form-control{{ hasError('sets.down_text_min') }}" id="down_text_min" name="sets[down_text_min]" value="{{ old('sets.down_text_min', $settings['down_text_min']) }}" placeholder="{{ __('main.min') }}" required>
            <input type="number" class="form-control{{ hasError('sets.down_text_max') }}" name="sets[down_text_max]" value="{{ old('sets.down_text_max', $settings['down_text_max']) }}" placeholder="{{ __('main.max') }}" required>
        </div>
        <div class="invalid-feedback d-block">
            <div>{{ textError('sets.down_text_min') }}</div>
            <div>{{ textError('sets.down_text_max') }}</div>
        </div>
    </div>

    <div class="mb-3">
        <label for="down_link_min" class="form-label">{{ __('load::loads.loads_link_length') }}:</label>
        <div class="d-flex gap-2">
            <input type="number" class="form-control{{ hasError('sets.down_link_min') }}" id="down_link_min" name="sets[down_link_min]" value="{{ old('sets.down_link_min', $settings['down_link_min']) }}" placeholder="{{ __('main.min') }}" required>
            <input type="number" class="form-control{{ hasError('sets.down_link_max') }}" name="sets[down_link_max]" value="{{ old('sets.down_link_max', $settings['down_link_max']) }}" placeholder="{{ __('main.max') }}" required>
        </div>
        <div class="invalid-feedback d-block">
            <div>{{ textError('sets.down_link_min') }}</div>
            <div>{{ textError('sets.down_link_max') }}</div>
        </div>
    </div>

    <div class="mb-3">
        <label for="down_category_min" class="form-label">{{ __('load::loads.loads_category_length') }}:</label>
        <div class="d-flex gap-2">
            <input type="number" class="form-control{{ hasError('sets.down_category_min') }}" id="down_category_min" name="sets[down_category_min]" value="{{ old('sets.down_category_min', $settings['down_category_min']) }}" placeholder="{{ __('main.min') }}" required>
            <input type="number" class="form-control{{ hasError('sets.down_category_max') }}" name="sets[down_category_max]" value="{{ old('sets.down_category_max', $settings['down_category_max']) }}" placeholder="{{ __('main.max') }}" required>
        </div>
        <div class="invalid-feedback d-block">
            <div>{{ textError('sets.down_category_min') }}</div>
            <div>{{ textError('sets.down_category_max') }}</div>
        </div>
    </div>

    <div class="mb-3{{ hasError('sets.feed_downs_show') }}">
        <label class="form-label">{{ __('load::loads.feed_downs_show') }}:</label>
        <div class="form-check form-switch">
            <input type="hidden" value="0" name="sets[feed_downs_show]">
            <input type="checkbox" role="switch" class="form-check-input" value="1" name="sets[feed_downs_show]" id="feed_downs_show"{{ old('sets.feed_downs_show', $settings['feed_downs_show']) ? ' checked' : '' }}>
            <label for="feed_downs_show" class="form-check-label">{{ __('load::loads.feed_downs_show') }}</label>
        </div>
    </div>

    <div class="mb-3{{ hasError('sets.feed_downs_rating') }}">
        <label for="feed_downs_rating" class="form-label">{{ __('load::loads.feed_downs_rating') }}:</label>
        <input type="number" class="form-control" id="feed_downs_rating" name="sets[feed_downs_rating]" value="{{ old('sets.feed_downs_rating', $settings['feed_downs_rating']) }}" required>
        <div class="invalid-feedback">{{ textError('sets.feed_downs_rating') }}</div>
    </div>

    <button class="btn btn-primary">{{ __('main.save') }}</button>
</form>
@stop

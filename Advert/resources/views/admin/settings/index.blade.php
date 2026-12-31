@extends('admin/settings/layout')

@section('title', __('advert::adverts.settings'))

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.index') }}">{{ __('index.panel') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.modules.index') }}">{{ __('index.modules') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.modules.module', ['module' => 'advert']) }}">{{ __('admin.modules.module') }} {{ __('index.advertising') }}</a></li>
            <li class="breadcrumb-item active">{{ __('advert::adverts.settings') }}</li>
        </ol>
    </nav>
@stop

@section('settings')
    <div class="section-form mb-3 shadow">
        <form method="post" action="{{ route('advert.settings.update') }}">
            @csrf

            <h5 class="mb-3">{{ __('advert::adverts.settings_user') }}</h5>

            <div class="form-check form-switch mb-3">
                <input type="hidden" value="0" name="sets[rekuseractive]">
                <input type="checkbox" role="switch" class="form-check-input" value="1" name="sets[rekuseractive]" id="rekuseractive"{{ old('sets.rekuseractive', $settings['rekuseractive'] ?? 1) ? ' checked' : '' }}>
                <label class="form-check-label" for="rekuseractive">{{ __('advert::adverts.adverts_active') }}</label>
            </div>

            <div class="mb-3{{ hasError('sets.rekusershow') }}">
                <label for="rekusershow" class="form-label">{{ __('advert::adverts.adverts_count_links') }}:</label>
                <input type="number" class="form-control" id="rekusershow" name="sets[rekusershow]" min="1" value="{{ old('sets.rekusershow', $settings['rekusershow'] ?? 1) }}" required>
                <div class="invalid-feedback">{{ textError('sets.rekusershow') }}</div>
            </div>

            <div class="mb-3{{ hasError('sets.rekuserprice') }}">
                <label for="rekuserprice" class="form-label">{{ __('advert::adverts.adverts_price') }}:</label>
                <input type="number" class="form-control" id="rekuserprice" name="sets[rekuserprice]" maxlength="8" value="{{ old('sets.rekuserprice', $settings['rekuserprice'] ?? 1000) }}" required>
                <div class="invalid-feedback">{{ textError('sets.rekuserprice') }}</div>
            </div>

            <div class="mb-3{{ hasError('sets.rekuserpoint') }}">
                <label for="rekuserpoint" class="form-label">{{ __('advert::adverts.adverts_points') }}:</label>
                <input type="number" class="form-control" id="rekuserpoint" name="sets[rekuserpoint]" maxlength="3" value="{{ old('sets.rekuserpoint', $settings['rekuserpoint'] ?? 50) }}" required>
                <div class="invalid-feedback">{{ textError('sets.rekuserpoint') }}</div>
            </div>

            <div class="mb-3{{ hasError('sets.rekuseroptprice') }}">
                <label for="rekuseroptprice" class="form-label">{{ __('advert::adverts.adverts_option') }}:</label>
                <input type="number" class="form-control" id="rekuseroptprice" name="sets[rekuseroptprice]" maxlength="8" value="{{ old('sets.rekuseroptprice', $settings['rekuseroptprice'] ?? 100) }}" required>
                <div class="invalid-feedback">{{ textError('sets.rekuseroptprice') }}</div>
            </div>

            <div class="mb-3{{ hasError('sets.rekusertime') }}">
                <label for="rekusertime" class="form-label">{{ __('advert::adverts.adverts_term') }}:</label>
                <input type="number" class="form-control" id="rekusertime" name="sets[rekusertime]" maxlength="3" value="{{ old('sets.rekusertime', $settings['rekusertime'] ?? 24) }}" required>
                <div class="invalid-feedback">{{ textError('sets.rekusertime') }}</div>
            </div>

            <div class="mb-3{{ hasError('sets.rekuserpost') }}">
                <label for="rekuserpost" class="form-label">{{ __('advert::adverts.adverts_per_page') }}:</label>
                <input type="number" class="form-control" id="rekuserpost" name="sets[rekuserpost]" maxlength="2" value="{{ old('sets.rekuserpost', $settings['rekuserpost'] ?? 10) }}" required>
                <div class="invalid-feedback">{{ textError('sets.rekuserpost') }}</div>
            </div>

            <hr>

            <h5 class="mb-3">{{ __('advert::adverts.settings_admin') }}</h5>

            <div class="mb-3{{ hasError('sets.rekadmintime') }}">
                <label for="rekadmintime" class="form-label">{{ __('advert::adverts.adverts_admin_term') }}:</label>
                <input type="number" class="form-control" id="rekadmintime" name="sets[rekadmintime]" maxlength="3" value="{{ old('sets.rekadmintime', $settings['rekadmintime'] ?? 7) }}" required>
                <div class="invalid-feedback">{{ textError('sets.rekadmintime') }}</div>
            </div>

            <button class="btn btn-primary">{{ __('main.save') }}</button>
        </form>
    </div>
@stop

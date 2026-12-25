@php($current = old('new_year_hat', $hat))
<div class="section-form mb-3 shadow">
    <div class="section-title"><i class="far fa-snowflake"></i> {{ __('new_year::new_year.hat') }}</div>

    <div class="{{ hasError('new_year_hat') }}">
        @foreach (\Modules\NewYear\Models\NewYearHat::HATS as $name)
            <div class="form-check form-check-inline">
                <input type="radio" class="form-check-input" id="new_year_hat_{{ $name }}" name="new_year_hat" value="{{ $name }}"{{ $current === $name ? ' checked' : '' }}>
                <label class="form-check-label" for="new_year_hat_{{ $name }}">
                    @if ($name !== 'none')
                        <img src="{{ asset('assets/modules/newyears/img/' . $name . '.svg') }}" alt="" width="42" height="30">
                    @endif
                    {{ __('new_year::new_year.hat_' . $name) }}
                </label>
            </div>
        @endforeach
        <div class="invalid-feedback">{{ textError('new_year_hat') }}</div>
    </div>
    <div class="form-text">{{ __('new_year::new_year.hat_help') }}</div>
</div>

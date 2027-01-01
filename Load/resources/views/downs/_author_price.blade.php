<form action="{{ route('downs.price', ['id' => $down->id]) }}" method="post" class="my-2">
    @csrf
    <label for="price" class="form-label">{{ __('load::loads.price') }}:</label>
    <div class="input-group{{ hasError('price') }}">
        <input type="number" class="form-control" id="price" name="price" min="0" max="{{ setting('down_price_max') }}" value="{{ old('price', $down->price) }}">
        <button class="btn btn-primary">{{ __('main.save') }}</button>
    </div>
    <div class="invalid-feedback">{{ textError('price') }}</div>
    <div class="form-text">{{ __('load::loads.price_hint', ['max' => setting('down_price_max'), 'fee' => setting('down_paid_fee')]) }}</div>
</form>

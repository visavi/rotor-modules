<form class="mt-3" action="{{ route('payments.appearance', ['type' => $type]) }}" method="post">
    @csrf
    <div class="mb-3{{ hasError($type) }}">
        <label for="{{ $type }}" class="form-label">{{ __('users.personal_' . $type) }}:</label>
        @if ($type === \Modules\Payment\Models\Order::TYPE_COLOR)
            <div class="input-group">
                <input type="text" class="form-control colorpicker" id="color" name="color" maxlength="7" value="{{ old('color', $user->color) }}" required>
                <input type="color" class="form-control form-control-color colorpicker-addon" value="{{ old('color', $user->color) ?? '#000000' }}">
            </div>
        @else
            <input type="text" class="form-control" id="status" name="status" minlength="3" maxlength="25" value="{{ old('status', $user->status) }}" required>
        @endif
        <div class="invalid-feedback">{{ textError($type) }}</div>
    </div>

    @include('payment::_receipt_email', ['id' => $type . '-email'])

    <button class="btn btn-primary"><i class="fas fa-credit-card"></i> {{ __('payment::payments.appearance.buy', ['price' => $price, 'currency' => setting('currency')]) }}</button>
    <div class="form-text">{{ __('payment::payments.appearance.hint') }}</div>
</form>

@if (! $profileEmail)
    <div class="mb-3{{ hasError('receipt_email') }}">
        <label for="{{ $id }}" class="form-label">{{ __('payment::payments.receipt_email') }}:</label>
        <input type="email" class="form-control" id="{{ $id }}" name="receipt_email" maxlength="100" value="{{ old('receipt_email') }}" required>
        <div class="invalid-feedback">{{ textError('receipt_email') }}</div>
    </div>
@endif

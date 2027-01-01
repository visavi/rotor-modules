<form method="post">
    @csrf
    <div class="mb-3{{ hasError('category_id') }}">
        <label for="inputCategory" class="form-label">{{ __('load::loads.load') }}:</label>

        <?php $inputCategory = (int) old('category_id', $down->category_id ?? $cid); ?>
        <select class="form-select" id="inputCategory" name="category_id">
            @foreach ($categories as $category)
                <option value="{{ $category->id }}"{{ $inputCategory === $category->id ? ' selected' : '' }}{{ $category->closed && $category->id !== $down->category_id ? ' disabled' : '' }}>
                    {{ str_repeat('–', $category->depth) }} {{ $category->name }}
                </option>
            @endforeach
        </select>
        <div class="invalid-feedback">{{ textError('category_id') }}</div>
    </div>

    <div class="mb-3{{ hasError('title') }}">
        <label for="title" class="form-label">{{ __('load::loads.down_title') }}:</label>
        <input class="form-control" name="title" id="title" maxlength="{{ setting('down_title_max') }}" value="{{ old('title', $down->title) }}" required>
        <div class="invalid-feedback">{{ textError('title') }}</div>
    </div>

    <div class="mb-3{{ hasError('text') }}">
        <label for="text" class="form-label">{{ __('load::loads.down_text') }}:</label>
        <textarea class="form-control tiptap" data-relate-type="{{ $down->getMorphClass() }}" data-relate-id="{{ $down->id ?? 0 }}" id="text" name="text" rows="5" maxlength="{{ setting('down_text_max') }}">{{ old('text', $down->text) }}</textarea>
        <div class="invalid-feedback">{{ textError('text') }}</div>
        <span class="js-textarea-counter"></span>
    </div>

    @if (setting('down_paid'))
        <div class="mb-3{{ hasError('price') }}">
            <label for="price" class="form-label">{{ __('load::loads.price') }}:</label>
            <input type="number" class="form-control" id="price" name="price" min="0" max="{{ setting('down_price_max') }}" value="{{ old('price', $down->price) }}">
            <div class="invalid-feedback">{{ textError('price') }}</div>
            <div class="form-text">{{ __('load::loads.price_hint', ['max' => setting('down_price_max'), 'fee' => setting('down_paid_fee')]) }}</div>
        </div>
    @endif

    @if (setting('down_allow_links'))
        <a class="mb-3 ms-3 float-end js-links-add" href="#">{{ __('load::loads.add_link') }}</a>
    @endif

    @php $links = array_values(array_diff((array) old('links', $down->links), [''])); @endphp
    @if (setting('down_allow_links'))
        <div class="mb-3{{ hasError('links*') }}">
            <div class="js-links-list">
                @for ($i = 0, $countLinks = count($links); $i < $countLinks; $i++)
                    <div class="input-group mt-1 js-links-append">
                        <input class="form-control" name="links[]" type="text" value="{{ $links[$i] ?? '' }}" maxlength="{{ setting('down_link_max') }}" placeholder="https://">
                        <span class="input-group-text">
                            <a class="js-links-remove" href="#"><i class="fa fa-times"></i></a>
                        </span>
                    </div>
                @endfor
            </div>
            <div class="invalid-feedback">{{ textError('links*') }}</div>
        </div>
    @endif

    @include('app/_upload_file', [
        'model' => $down,
    ])

    <div class="mb-3">
        @include('app/_adult_field', ['model' => $down])
    </div>

    <button class="btn btn-primary">{{ $down->id ? __('main.edit') : __('main.upload') }}</button>
</form>

@push('scripts')
    <script type="module">
        const maxLinks = <?= (setting('maxfiles') - $down->files->count()) ?>;
        const linksAdd = document.querySelector('.js-links-add');
        const linksList = document.querySelector('.js-links-list');

        linksAdd?.addEventListener('click', function (e) {
            e.preventDefault();
            linksList.insertAdjacentHTML('beforeend', '<div class="input-group mt-1 js-links-append">' +
                '<input class="form-control" name="links[]" type="text" value="" maxlength="<?= setting('down_link_max') ?>" placeholder="https://">' +
                '<span class="input-group-text">' +
                '<a class="js-links-remove" href="#"><i class="fa fa-times"></i></a>' +
                '</span>' +
                '</div>');

            if (linksList.querySelectorAll('input').length >= maxLinks) {
                linksAdd.style.display = 'none';
            }
        });

        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.js-links-remove');
            if (!btn) return;
            e.preventDefault();
            btn.closest('.js-links-append').remove();
            if (linksList.querySelectorAll('input').length < maxLinks) {
                linksAdd.style.display = '';
            }
        });
    </script>
@endpush

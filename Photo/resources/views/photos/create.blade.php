@extends('layout')

@section('title', __('photo::photos.create_photo'))

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="{{ route('photos.index') }}">{{ __('photo::photos.photos') }}</a></li>
            <li class="breadcrumb-item active">{{ __('photo::photos.create_photo') }}</li>
        </ol>
    </nav>
@stop

@section('content')
    <div class="section-form mb-3 shadow">
        <form action="{{ route('photos.create') }}" method="post">
            @csrf
            <div class="mb-3{{ hasError('title') }}">
                <label for="inputTitle" class="form-label">{{ __('photo::photos.name') }}:</label>
                <input type="text" class="form-control" id="inputTitle" name="title" maxlength="{{ setting('photo_title_max') }}" value="{{ old('title') }}" required>
                <div class="invalid-feedback">{{ textError('title') }}</div>
            </div>

            <div class="mb-3{{ hasError('text') }}">
                <label for="text" class="form-label">{{ __('photo::photos.description') }}:</label>
                <textarea class="form-control tiptap" maxlength="{{ setting('photo_text_max') }}" id="text" rows="5" name="text">{{ old('text') }}</textarea>
                <div class="invalid-feedback">{{ textError('text') }}</div>
            </div>

            @include('app/_upload_media', [
                'model' => Modules\Photo\Models\Photo::getModel(),
                'files' => $files,
            ])

            <div class="form-check">
                <input type="hidden" value="0" name="closed">
                <input type="checkbox" class="form-check-input" value="1" name="closed" id="closed"{{ old('closed') ? ' checked' : '' }}>
                <label class="form-check-label" for="closed">{{ __('main.close_comments') }}</label>
            </div>

            @include('app/_adult_field', ['model' => null])

            <button class="btn btn-success">{{ __('main.add') }}</button>
        </form>
    </div>
@stop

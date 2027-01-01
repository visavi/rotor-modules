@extends('layout')

@section('title', __('photo::photos.photos'))

@section('header')
    <div class="float-end">
        <a class="btn btn-success" href="{{ route('photos.create') }}">{{ __('main.add') }}</a>
        <a class="btn btn-adaptive" href="{{ route('photos.index', ['page' => $photos->currentPage()]) }}"><i class="fas fa-eye"></i></a>
    </div>

    <h1>{{ __('photo::photos.photos') }}</h1>
@stop

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.index') }}">{{ __('index.panel') }}</a></li>
            <li class="breadcrumb-item active">{{ __('photo::photos.photos') }}</li>
        </ol>
    </nav>
@stop

@section('content')
    @if ($photos->isNotEmpty())
        @csrf
        @foreach ($photos as $photo)
            <div class="section mb-3 shadow">
                <div class="section-header d-flex align-items-start">
                    <div class="flex-grow-1">
                        <div class="section-title">
                            <i class="fa fa-image"></i>
                            <a href="{{ route('photos.view', ['id' => $photo->id]) }}">{{ $photo->title }}</a>
                            @include('app/_adult_badge', ['model' => $photo])
                        </div>
                    </div>

                    <div class="text-end">
                        <a href="{{ route('admin.photos.edit', ['id' => $photo->id, 'page' => $photos->currentPage()]) }}" data-bs-toggle="tooltip" title="{{ __('main.edit') }}"><i class="fas fa-pencil-alt text-muted"></i></a>
                        <form action="{{ route('admin.photos.delete', ['id' => $photo->id, 'page' => $photos->currentPage()]) }}" method="post" class="d-inline" data-confirm="{{ __('photo::photos.confirm_delete_photo') }}">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-link p-0 align-baseline" data-bs-toggle="tooltip" title="{{ __('main.delete') }}"><i class="fas fa-times text-muted"></i></button>
                        </form>
                    </div>
                </div>

                <div class="section-content">
                    @include('app/_media_slider', ['model' => $photo])

                    @if ($photo->text)
                        <div class="section-message">
                            {{ $photo->getText() }}
                        </div>
                    @endif

                    {{ __('main.added') }}: {{ $photo->user->getProfile() }} <small class="section-date text-muted fst-italic">{{ dateFixed($photo->created_at) }}</small><br>
                    <a href="{{ route('photos.view', ['id' => $photo->id]) }}">{{ __('main.comments') }}</a> <span class="badge bg-adaptive">{{ $photo->count_comments }}</span>
                </div>
            </div>
        @endforeach

        {{ $photos->links() }}

        <div class="mb-3">
            {{ __('photo::photos.total_photos') }}: <b>{{ $photos->total() }}</b>
        </div>

        @if (isAdmin('boss'))
            <form action="{{ route('admin.photos.restatement') }}" method="post">
                @csrf
                <button class="btn btn-primary">
                    <i class="fa fa-sync"></i> {{ __('main.recount') }}
                </button>
            </form>
        @endif
    @else
        {{ showError(__('photo::photos.empty_photos')) }}
    @endif
@stop

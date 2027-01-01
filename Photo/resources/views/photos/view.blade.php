@extends('layout')

@section('title', $photo->title)

@section('description', truncateDescription($photo->isAdultHidden() ? '' : $photo->text))
@section('canonical', $photo->getViewUrl())
@section('og_type', 'article')
@section('image', $photo->getOgImage())

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="{{ route('photos.index') }}">{{ __('photo::photos.photos') }}</a></li>
            {{-- Альбом пользователя закрыт для гостей --}}
            @if (auth()->check())
                <li class="breadcrumb-item"><a href="{{ route('photos.user-albums', ['user' => $photo->user->login]) }}">{{ __('photo::photos.album') }} {{ $photo->user->getName() }}</a></li>
            @endif
            <li class="breadcrumb-item active">{{ $photo->title }}</li>
        </ol>
    </nav>
@stop

@section('header')
    @if (auth()->check())
        @if (isAdmin())
            <div class="btn-group float-end">
                <button type="button" class="btn btn-adaptive dropdown-toggle" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                    <i class="fas fa-wrench"></i>
                </button>
                <div class="dropdown-menu dropdown-menu-end">
                    <a class="dropdown-item" href="{{ route('admin.photos.edit', ['id' => $photo->id]) }}">{{ __('main.edit') }}</a>
                    <form action="{{ route('admin.photos.delete', ['id' => $photo->id]) }}" method="post" class="d-inline" data-confirm="{{ __('photo::photos.confirm_delete_photo') }}">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-link dropdown-item">{{ __('main.delete') }}</button>
                    </form>
                </div>
            </div>
        @elsecan('update', $photo)
            <div class="btn-group float-end">
                <button type="button" class="btn btn-adaptive dropdown-toggle" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                    <i class="fas fa-wrench"></i>
                </button>
                <div class="dropdown-menu dropdown-menu-end">
                    <a class="dropdown-item" href="{{ route('photos.edit', ['id' => $photo->id]) }}">{{ __('main.edit') }}</a>
                    <form action="{{ route('photos.delete', ['id' => $photo->id]) }}" method="post" class="d-inline" data-confirm="{{ __('photo::photos.confirm_delete_photo') }}">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-link dropdown-item">{{ __('main.delete') }}</button>
                    </form>
                </div>
            </div>
        @endif
    @endif
    <h1>{{ $photo->title }}</h1>
@stop

@section('content')
    <div class="section mb-3 shadow">
        @if ($photo->isAdultHidden())
            @include('app/_adult', ['media' => true])
        @else
            @include('app/_media_slider', ['model' => $photo, 'files' => $photo->files])
        @endif

        <div class="section-content">
            @include('app/_adult_badge', ['model' => $photo])

            @if ($photo->text && ! $photo->isAdultHidden())
                <div class="section-message">
                    {{ $photo->getText() }}
                </div>
            @endif

            <div class="my-2 d-flex align-items-center gap-1">{{ __('main.rating') }}:
                @include('app/_rating', ['model' => $photo, 'vote' => $photo->vote])
            </div>

                {{ __('main.added') }}: {{ $photo->user->getProfile() }} <small class="section-date text-muted fst-italic">{{ dateFixed($photo->created_at) }}</small><br>
                {{ __('main.comments') }}: <span class="badge bg-adaptive">{{ $photo->count_comments }}</span>

            @hook('postEnd', $photo)

            @hook('share', ['url' => $photo->getViewUrl(), 'title' => $photo->title])
        </div>
    </div>

    <div class="section mb-3 shadow p-0 overflow-hidden" id="comments">
        <div class="px-3 py-2">
            <h5 class="mb-0"><i class="fa-regular fa-comment"></i> {{ __('main.comments') }}</h5>
        </div>
        <div class="px-3">
            @include('app/_comment_form', [
                'action' => route('photos.add-comment', ['id' => $photo->id]),
                'closed' => $photo->closed,
            ])

            @foreach ($comments as $comment)
                @include('app/_comment_item', ['action' => route('photos.add-comment', ['id' => $photo->id]), 'closed' => $photo->closed, 'ownerId' => $photo->user_id])
            @endforeach
        </div>
    </div>
@stop

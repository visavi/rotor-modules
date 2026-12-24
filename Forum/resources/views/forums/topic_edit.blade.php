@extends('layout')

@section('title', __('forum::forums.title_edit_topic'))

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="{{ route('forums.index') }}">{{ __('forum::forums.forums') }}</a></li>

            @foreach ($topic->forum->getParents() as $parent)
                <li class="breadcrumb-item"><a href="{{ route('forums.forum', ['id' => $parent->id]) }}">{{ $parent->title }}</a></li>
            @endforeach

            <li class="breadcrumb-item"><a href="{{ route('topics.topic', ['id' => $topic->id]) }}">{{ $topic->title }}</a></li>
            <li class="breadcrumb-item active">{{ __('forum::forums.title_edit_topic') }}</li>
        </ol>
    </nav>
@stop

@section('content')
    <i class="fa fa-pencil-alt"></i> <b>{{ $topic->user->getName() }}</b>
    @if ($post)
        <small class="section-date text-muted fst-italic">{{ dateFixed($post->created_at) }}</small>
    @endif
    <br>

    <div class="section-form mb-3 shadow">
        <form action="{{ route('topics.edit', ['id' => $topic->id]) }}" method="post">
            @csrf
            <div class="mb-3{{ hasError('title') }}">
                <label for="inputTitle" class="form-label">{{ __('forum::forums.topic') }}:</label>
                <input name="title" type="text" class="form-control" id="inputTitle"  maxlength="{{ setting('forum_title_max') }}" placeholder="{{ __('forum::forums.topic') }}" value="{{ old('title', $topic->title) }}" required>
                <div class="invalid-feedback">{{ textError('title') }}</div>
            </div>

            @if ($post)
                <div class="mb-3{{ hasError('text') }}">
                    <label for="text" class="form-label">{{ __('forum::forums.post') }}:</label>
                    <textarea class="form-control tiptap" maxlength="{{ setting('forum_text_max') }}" id="text" rows="5" name="text" data-relate-type="{{ $post->getMorphClass() }}" data-relate-id="{{ $post->id }}" required>{{ old('text', $post->text) }}</textarea>
                    <div class="invalid-feedback">{{ textError('text') }}</div>
                    <span class="js-textarea-counter"></span>
                </div>

                @include('app/_upload_file', ['model' => $post])
            @endif

            @if ($vote)
                <div class="mb-3{{ hasError('question') }}">
                    <label for="question" class="form-label">{{ __('forum::forums.question') }}:</label>
                    <input class="form-control" name="question" id="question" maxlength="{{ setting('vote_title_max') }}" value="{{ old('question', $vote->title) }}" required>
                    <div class="invalid-feedback">{{ textError('question') }}</div>
                </div>

                @if (! $vote->count)
                    @include('forum::forums/_vote_answers')
                @endif
            @endif

            <button class="btn btn-primary">{{ __('main.edit') }}</button>
        </form>
    </div>
@stop

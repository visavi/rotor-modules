@extends('layout')

@section('title', $article->title)

@section('description', truncateDescription($article->isAdultHidden() ? '' : $article->text))
@section('canonical', $article->getViewUrl())
@section('og_type', 'article')
@section('image', $article->getOgImage())

@section('header')
    @if (auth()->check())
        <div class="float-end">
            @can('update', $article)
                <a class="btn btn-success" href="{{ route('articles.edit', ['id' => $article->id]) }}">{{ __('main.change') }}</a>
            @endcan

            @if (isAdmin())
                <div class="btn-group">
                    <button type="button" class="btn btn-adaptive dropdown-toggle" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="fas fa-wrench"></i>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end">
                        <a class="dropdown-item" href="{{ route('admin.articles.edit', ['id' => $article->id]) }}">{{ __('main.edit') }}</a>
                        <form action="{{ route('admin.articles.delete', ['id' => $article->id]) }}" method="post" class="d-inline" data-confirm="{{ __('blog::blogs.confirm_delete_article') }}">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-link dropdown-item">{{ __('main.delete') }}</button>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    @endif

    <h1>{{ $article->title }} <small>({{ __('main.rating') }}: {{ formatNum($article->rating) }})</small></h1>
@stop

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="{{ route('blogs.index') }}">{{ __('blog::blogs.blogs') }}</a></li>

            @foreach ($article->category->getParents() as $parent)
                <li class="breadcrumb-item"><a href="{{ route('blogs.blog', ['id' => $parent->id]) }}">{{ $parent->name }}</a></li>
            @endforeach

            <li class="breadcrumb-item active">{{ $article->title }}</li>
        </ol>
    </nav>
@stop

@section('content')
    @if (! $article->active)
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-triangle"></i> {{ __('blog::blogs.article_not_active_text') }}<br>
        </div>
    @endif

    @if (! $article->isPublished())
        <div class="alert alert-info">
            <i class="fas fa-exclamation-triangle"></i> {{ __('blog::blogs.article_delayed_text') }}<br>
        </div>
    @endif

    @if ($article->draft)
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle"></i> {{ __('blog::blogs.article_draft_text') }}<br>
        </div>
    @endif

    <div class="section mb-3 shadow">
        @include('app/_adult_badge', ['model' => $article])

        @if ($article->isAdultHidden())
            @include('app/_adult')
        @else
            @if ($article->getDetachedMedia()->isNotEmpty())
                @include('app/_media_slider', ['model' => $article, 'files' => $article->getDetachedMedia()])
            @endif

            <div class="section-message">
                {{ $article->getText() }}
            </div>
        @endif

        {{ __('main.added') }}: {{ $article->user->getProfile() }}
        <small class="section-date text-muted fst-italic">{{ dateFixed($article->created_at) }}</small><br>

        <div class="my-3 fst-italic">
            <i class="fa fa-tag"></i>
            @foreach ($article->tags as $tag)
                <a href="{{ route('blogs.tag', ['tag' => urlencode($tag->name)]) }}">{{ $tag->name }}</a> {{ ! $loop->last ? ', ' : '' }}
            @endforeach
        </div>

        <div class="d-flex align-items-center gap-1">{{ __('main.rating') }}:
            @include('app/_rating', ['model' => $article, 'vote' => $article->poll?->vote])
        </div>

        <i class="fa fa-eye"></i> {{ __('main.views') }}: {{ $article->visits }}<br>
        <i class="fa fa-comment"></i> {{ __('main.comments') }}: <span class="badge bg-adaptive">{{ $article->count_comments }}</span>

        @hook('postEnd', $article)

        @hook('share', ['url' => $article->getViewUrl(), 'title' => $article->title])
    </div>

    <div class="section mb-3 shadow p-0 overflow-hidden" id="comments">
        <div class="px-3 py-2">
            <h5 class="mb-0"><i class="fa-regular fa-comment"></i> {{ __('main.comments') }}</h5>
        </div>
        <div class="px-3">
            @include('app/_comment_form', [
                'action' => route('articles.add-comment', ['id' => $article->id]),
                'closed' => $article->closed,
            ])

            @foreach ($comments as $comment)
                @include('app/_comment_item', ['action' => route('articles.add-comment', ['id' => $article->id]), 'closed' => $article->closed, 'ownerId' => $article->user_id])
            @endforeach
        </div>
    </div>
@stop

@extends('layout')

@section('title', sprintf('%s (%s)', __('blog::blogs.articles_all'), __('main.page_num', ['page' => $articles->currentPage()])))

@section('header')

    @if (auth()->check())
        <div class="float-end">
            <a class="btn btn-success" href="{{ route('blogs.create') }}">{{ __('blog::blogs.add') }}</a>
        </div>
    @endif

    <h1>{{ __('blog::blogs.articles_all') }}</h1>
@stop

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="{{ route('blogs.index') }}">{{ __('blog::blogs.blogs') }}</a></li>
            <li class="breadcrumb-item active">{{ __('blog::blogs.articles_all') }}</li>
        </ol>
    </nav>
@stop

@section('content')
    @if ($articles->isNotEmpty())
        @foreach ($articles as $article)
            <div class="card mb-3">
                <div class="card-body">
                    <h5 class="card-title"><a href="{{ route('articles.view', ['slug' => $article->slug]) }}">{{ $article->title }}</a> <span class="badge bg-adaptive">{{ formatNum($article->rating) }}</span></h5>
                    @include('app/_adult_badge', ['model' => $article])

                    @if ($article->category->parent->id)
                        <a href="{{ route('blogs.blog', ['id' => $article->category->parent->id]) }}">{{ $article->category->parent->name }}</a> /
                    @endif

                    <a href="{{ route('blogs.blog', ['id' => $article->category->id]) }}">{{ $article->category->name }}</a>

                    @if ($article->isAdultHidden())
                        @include('app/_adult')
                    @else
                        <p class="card-text">
                            {{ $article->getText() }}
                        </p>
                    @endif
                </div>
                <div class="card-footer text-muted">
                    {{ __('main.author') }}: {{ $article->user->getProfile() }} <small class="section-date text-muted fst-italic">{{ dateFixed($article->created_at) }}</small>
                    {{ __('main.views') }}: {{ $article->visits }}
                    <div class="float-end">
                        <a href="{{ route('articles.view', ['slug' => $article->slug]) }}#comments">{{ __('main.comments') }}</a> <span class="badge bg-adaptive">{{ $article->count_comments }}</span>
                    </div>
                </div>
            </div>
        @endforeach

        {{ $articles->links() }}
    @else
        {{ showError(__('blog::blogs.empty_articles')) }}
    @endif

    <a href="{{ route('blogs.tags') }}">{{ __('blog::blogs.tag_cloud') }}</a>
    @if (auth()->check())
        / <a href="{{ route('blogs.authors') }}">{{ __('blog::blogs.authors') }}</a>
    @endif
@stop

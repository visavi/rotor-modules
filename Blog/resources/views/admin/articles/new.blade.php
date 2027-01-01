@extends('layout')

@section('title', sprintf('%s - %s (%s)', __('blog::blogs.blogs'), __('blog::blogs.new_articles'), __('main.page_num', ['page' => $articles->currentPage()])))

@section('header')
    <h1>{{ __('blog::blogs.new_articles') }}</h1>
@stop

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.index') }}">{{ __('index.panel') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.blogs.index') }}">{{ __('blog::blogs.blogs') }}</a></li>
            <li class="breadcrumb-item active">{{ __('blog::blogs.new_articles') }}</li>
        </ol>
    </nav>
@stop

@section('content')
    @if ($articles->isNotEmpty())
        @foreach ($articles as $article)
            <div class="section mb-3 shadow">
                <div class="section-title">
                    <i class="fa fa-pencil-alt"></i>
                    <a href="{{ route('articles.view', ['slug' => $article->slug]) }}">{{ $article->title }}</a> <span class="badge bg-adaptive">{{ formatNum($article->rating) }}</span>
                    @include('app/_adult_badge', ['model' => $article])

                    <div class="float-end">
                        <a href="{{ route('admin.articles.edit', ['id' => $article->id]) }}" title="{{ __('main.edit') }}"><i class="fa fa-pencil-alt"></i></a>

                        @if (isAdmin('boss'))
                            <form action="{{ route('admin.articles.delete', ['id' => $article->id]) }}" method="post" class="d-inline" data-confirm="{{ __('blog::blogs.confirm_delete_article') }}">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-link p-0" title="{{ __('main.delete') }}"><i class="fa fa-times"></i></button>
                            </form>
                        @endif
                    </div>
                </div>

                @if (! $article->active)
                    <span class="badge bg-danger">{{ __('blog::blogs.not_active') }}</span>
                @endif

                @if (! $article->isPublished())
                    <span class="badge bg-info">{{ __('blog::blogs.delayed') }}</span>
                @endif

                <div class="section-content">
                    <div class="mb-2">
                        {{ __('blog::blogs.blog') }}: <a href="{{ route('blogs.blog', ['id' => $article->category->id]) }}">{{ $article->category->name }}</a><br>
                        {{ __('main.author') }}: {{ $article->user->getProfile() }} <small class="section-date text-muted fst-italic">{{ dateFixed($article->created_at) }}</small>
                    </div>

                    <i class="fa fa-comment"></i> <a href="{{ route('articles.view', ['slug' => $article->slug]) }}">{{ __('main.comments') }}</a> <span class="badge bg-adaptive">{{ $article->count_comments }}</span>
                </div>
            </div>
        @endforeach

        {{ $articles->links() }}

        <div class="mb-3">
            {{ __('blog::blogs.total_articles') }}: <b>{{ $articles->total() }}</b>
        </div>
    @else
        {{ showError(__('blog::blogs.empty_articles')) }}
    @endif
@stop

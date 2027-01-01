@extends('layout')

@section('title', sprintf('%s - %s (%s)', __('blog::blogs.blogs'), __('blog::blogs.new_articles'), __('main.page_num', ['page' => $articles->currentPage()])))

@section('header')
    <h1>{{ __('blog::blogs.new_articles') }}</h1>
@stop

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="{{ route('blogs.index') }}">{{ __('blog::blogs.blogs') }}</a></li>
            <li class="breadcrumb-item active">{{ __('blog::blogs.new_articles') }}</li>
        </ol>
    </nav>
@stop

@section('content')
    @if ($articles->isNotEmpty())
        <div class="sort-links border-bottom pb-3 mb-3">
            {{ __('main.sort') }}:
            @foreach ($sorting as $key => $option)
                <a href="{{ route('articles.index', ['sort' => $key, 'order' => $option['inverse'] ?? 'desc']) }}" class="badge bg-{{ $option['badge'] ?? 'adaptive' }}">
                    {{ $option['label'] }}{{ $option['icon'] ?? '' }}
                </a>
            @endforeach
        </div>

        @foreach ($articles as $article)
            <div class="section mb-3 shadow">
                <div class="d-flex align-items-center mb-2">
                    <div class="flex-grow-1">
                        <i class="fa fa-pencil-alt"></i>
                        <a href="{{ route('articles.view', ['slug' => $article->slug]) }}" class="section-title">{{ $article->title }}</a>
                        @include('app/_adult_badge', ['model' => $article])
                    </div>
                    <div class="ms-2 flex-shrink-0">
                        @include('app/_rating', ['model' => $article, 'vote' => $article->poll?->vote])
                    </div>
                </div>

                <div class="section-content mb-2">
                    {{ __('blog::blogs.blog') }}: <a href="{{ route('blogs.blog', ['id' => $article->category_id]) }}">{{ $article->category->name }}</a><br>
                    {{ __('main.views') }}: {{ $article->visits }}<br>

                    <div class="section-body">
                        <span class="avatar-micro">{{ $article->user->getAvatarImage() }}</span> {{ $article->user->getProfile() }}
                        <small class="section-date text-muted fst-italic">{{ dateFixed($article->created_at) }}</small><br>
                    </div>
                </div>

                <i class="fa-regular fa-comment"></i> <a href="{{ route('articles.view', ['slug' => $article->slug]) }}#comments">{{ __('main.comments') }}</a> <span class="badge bg-adaptive">{{ $article->count_comments }}</span>
            </div>
        @endforeach
    @else
        {{ showError(__('blog::blogs.empty_articles')) }}
    @endif

    {{ $articles->links() }}
@stop

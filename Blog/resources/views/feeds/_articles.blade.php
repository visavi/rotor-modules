<div class="section mb-3 shadow">
    <ol class="breadcrumb mb-1">
        <li class="breadcrumb-item">
            <i class="fa-regular fa-note-sticky"></i> <a href="{{ route('blogs.index') }}" class="text-muted">{{ __('blog::blogs.blogs') }}</a>
        </li>

        @if ($post->category->parent->id)
            <li class="breadcrumb-item">
                <a href="{{ route('blogs.blog', ['id' => $post->category->parent->id]) }}" class="text-muted">{{ $post->category->parent->name }}</a>
            </li>
        @endif

        <li class="breadcrumb-item">
            <a href="{{ route('blogs.blog', ['id' => $post->category->id]) }}" class="text-muted">{{ $post->category->name }}</a>
        </li>
    </ol>

    <div class="section-header d-flex align-items-start">
        <div class="flex-grow-1">
            <div class="section-title">
                <h3><a class="post-title" href="{{ route('articles.view', ['slug' => $post->slug]) }}">{{ $post->title }}</a></h3>
                @include('app/_adult_badge', ['model' => $post])
            </div>
        </div>

        <div class="ms-2 flex-shrink-0">
            @include('app/_rating', ['model' => $post, 'vote' => $polls[$post::$morphName][$post->id] ?? null])
        </div>
    </div>

    <div class="section-content short-view">
        @if ($post->isAdultHidden())
            @include('app/_adult')
        @else
            @if ($post->getDetachedMedia()->isNotEmpty())
                @include('app/_media_slider', ['model' => $post, 'files' => $post->getDetachedMedia()])
            @endif

            <div class="section-message">
                {{ $post->getText() }}
            </div>
        @endif
    </div>

    <div class="section-body">
        <span class="avatar-micro">{{ $post->user->getAvatarImage() }}</span> {{ $post->user->getProfile() }}
        <small class="section-date text-muted fst-italic">{{ dateFixed($post->created_at) }}</small>
    </div>

    @hook('postEnd', $post)

    <i class="fa-regular fa-comment"></i> <a href="{{ route('articles.view', ['slug' => $post->slug]) }}#comments">{{ __('main.comments') }}</a> <span class="badge bg-adaptive">{{ $post->count_comments }}</span>
</div>

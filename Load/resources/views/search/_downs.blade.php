<div class="section mb-3 shadow">
    <ol class="breadcrumb mb-1">
        <li class="breadcrumb-item">
            <i class="fa-solid fa-download"></i> <a href="{{ route('loads.index') }}" class="text-muted">{{ __('load::loads.loads') }}</a>
        </li>

        <li class="breadcrumb-item">
            <a href="{{ route('loads.load', ['id' => $post->category_id]) }}" class="text-muted">{{ $post->category->name }}</a>
        </li>
    </ol>

    <div class="section-header d-flex align-items-start">
        <div class="flex-grow-1">
            <div class="section-title">
                <h3><a class="post-title" href="{{ route('downs.view', ['id' => $post->id]) }}">{{ $post->title }}</a></h3>
                @include('load::downs/_price', ['down' => $post])
                @include('app/_adult_badge', ['model' => $post])
            </div>
        </div>
    </div>

    <div class="section-content short-view">
        @if ($post->isAdultHidden())
            @include('app/_adult')
        @else
            <div class="section-message">
                {{ renderHtml($post->text) }}
            </div>
        @endif

        <small class="section-date text-muted fst-italic">{{ dateFixed($post->created_at) }}</small>
    </div>
</div>

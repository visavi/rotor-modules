<div class="section mb-3 shadow">
    <ol class="breadcrumb mb-1">
        <li class="breadcrumb-item">
            <i class="fa-solid fa-download"></i> <a href="{{ route('loads.index') }}" class="text-muted">{{ __('load::loads.loads') }}</a>
        </li>

        @if ($post->category->parent->id)
            <li class="breadcrumb-item">
                <a href="{{ route('loads.load', ['id' => $post->category->parent->id]) }}" class="text-muted">{{ $post->category->parent->name }}</a>
            </li>
        @endif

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

        <div class="ms-2 flex-shrink-0">
            @include('app/_rating', ['model' => $post, 'vote' => $polls[$post->getMorphClass()][$post->id] ?? null])
        </div>
    </div>

    <div class="section-content short-view">
        @if ($post->isAdultHidden())
            @include('app/_adult', ['media' => $post->getDetachedMedia()->isNotEmpty()])
        @else
            @if ($post->getDetachedMedia()->isNotEmpty())
                @include('app/_media_slider', ['model' => $post, 'files' => $post->getDetachedMedia()])
            @endif

            <div class="section-message">
                {{ $post->getText() }}
            </div>

            @if ($post->isLocked())
                @include('load::downs/_locked_files', ['down' => $post])

                <a class="btn btn-sm btn-success" href="{{ route('downs.view', ['id' => $post->id]) }}"><i class="fa fa-coins"></i> {{ __('load::loads.purchase_buy', ['price' => plural($post->price, setting('moneyname'))]) }}</a>
            @elseif ($post->links || $post->files->isNotEmpty())
                @foreach ($post->getFiles() as $file)
                    <div class="media-file">
                        @if ($file->path && file_exists(public_path($file->path)))
                            @if ($file->isAudio())
                                <div>
                                    <audio src="{{ $file->path }}" style="max-width:100%;" preload="metadata" controls controlsList="{{ $allowDownload ? null : 'nodownload' }}"></audio>
                                </div>
                            @endif

                            @if ($file->isVideo())
                                <div>
                                    <video src="{{ $file->path }}" class="img-fluid rounded" preload="metadata" controls playsinline controlsList="{{ $allowDownload ? null : 'nodownload' }}"></video>
                                </div>
                            @endif

                            {{ icons($file->extension) }}
                            <b>{{ $file->name }}</b> ({{ formatSize($file->size) }})<br>

                            @if ($allowDownload)
                                <a class="btn btn-sm btn-success" href="{{ route('downs.download', ['id' => $post->id, 'fid' => $file->id]) }}"><i class="fa fa-download"></i> {{ __('main.download') }}</a><br>
                            @endif
                        @else
                            <i class="fa fa-download"></i> {{ __('main.file_not_found') }}
                        @endif
                    </div>
                @endforeach

                @if ($post->links && $allowDownload)
                    @foreach ($post->links as $linkId => $link)
                        <div class="media-file mb-3">
                            <b>{{ basename($link) }}</b><br>
                            <a class="btn btn-sm btn-success" href="{{ route('downs.download-link', ['id' => $post->id, 'lid' => $linkId]) }}"><i class="fa fa-download"></i> {{ __('main.download') }}</a><br>
                        </div>
                    @endforeach
                @endif

                @if (! $allowDownload)
                    {{ showError(__('load::loads.download_login', ['url' => route('login')])) }}
                @endif
            @else
                {{ showError(__('main.not_uploaded')) }}
            @endif
        @endif
    </div>

    <div class="section-body">
        <span class="avatar-micro">{{ $post->user->getAvatarImage() }}</span> {{ $post->user->getProfile() }}
        <small class="section-date text-muted fst-italic">{{ dateFixed($post->created_at) }}</small>
    </div>

    @hook('postEnd', $post)

    <i class="fa-regular fa-comment"></i> <a href="{{ route('downs.view', ['id' => $post->id]) }}#comments">{{ __('main.comments') }}</a> <span class="badge bg-adaptive">{{ $post->count_comments }}</span>
</div>

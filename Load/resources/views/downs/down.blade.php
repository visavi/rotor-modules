@extends('layout')

@section('title', $down->title)

@section('description', truncateDescription($down->isAdultHidden() ? '' : $down->text))
@section('canonical', $down->getViewUrl())
@section('og_type', 'article')
@section('image', $down->getOgImage())

@section('header')
    <div class="float-end">
        @can('update', $down)
            <a class="btn btn-success" href="{{ route('downs.edit', ['id' => $down->id]) }}">{{ __('main.change') }}</a>
        @endcan

        @if (isAdmin('admin'))
            <a class="btn btn-adaptive" href="{{ route('admin.downs.edit', ['id' => $down->id]) }}"><i class="fas fa-wrench"></i></a>
        @endif
    </div>

    <h1>{{ $down->title }}</h1>
@stop

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="{{ route('loads.index') }}">{{ __('load::loads.loads') }}</a></li>

            @foreach ($down->category->getParents() as $parent)
                <li class="breadcrumb-item"><a href="{{ route('loads.load', ['id' => $parent->id]) }}">{{ $parent->name }}</a></li>
            @endforeach

            <li class="breadcrumb-item active">{{ $down->title }}</li>
        </ol>
    </nav>
@stop

@section('content')
    @if (! $down->active)
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle"></i> {{ __('load::loads.pending_down1') }}
        </div>
    @endif

    <div class="section mb-3 shadow">
    <div class="section-content">
        @include('app/_adult_badge', ['model' => $down])

        @if ($down->isAdultHidden())
            @include('app/_adult', ['media' => $down->getDetachedMedia()->isNotEmpty()])
        @else
            @if ($down->getDetachedMedia()->isNotEmpty())
                @include('app/_media_slider', ['model' => $down, 'files' => $down->getDetachedMedia()])
            @endif

            <div class="section-message">
                {{ $down->getText() }}
            </div>

            @if ($locked)
                @include('load::downs/_locked_files')

                @if (auth()->check())
                    <form action="{{ route('downs.buy', ['id' => $down->id]) }}" method="post" data-confirm="{{ __('load::loads.purchase_confirm', ['price' => plural($down->price, setting('moneyname'))]) }}">
                        @csrf
                        <input type="hidden" name="price" value="{{ $down->price }}">
                        <button class="btn btn-success"><i class="fa fa-coins"></i> {{ __('load::loads.purchase_buy', ['price' => plural($down->price, setting('moneyname'))]) }}</button>
                    </form>
                @else
                    @include('load::downs/_price')
                    {{ showError(__('load::loads.purchase_login', ['url' => route('login')])) }}
                @endif
            @elseif ($down->links || $down->files->isNotEmpty())
                {{-- Видео играет в слайдере, но купленное нужно ещё и скачать --}}
                @foreach ($down->isPaid() ? $down->getPaidFiles() : $down->getFiles() as $file)
                    <div class="media-file mb-3">
                        @if ($file->path && file_exists(public_path($file->path)))
                            @if ($file->extension === 'mp3')
                                <div>
                                    <audio src="{{ $file->path }}" style="max-width:100%;" preload="metadata" controls controlsList="{{ $allowDownload ? null : 'nodownload' }}"></audio>
                                </div>
                            @endif

                            <div class="mb-2">
                                {{ icons($file->extension) }}
                                <b>{{ $file->name }}</b>
                                <span class="text-muted small">{{ formatSize($file->size) }}</span>
                            </div>

                            <div class="d-flex flex-wrap gap-2">
                                @if ($allowDownload)
                                    <a class="btn btn-success" href="{{ route('downs.download', ['id' => $down->id, 'fid' => $file->id ]) }}"><i class="fa fa-download"></i> {{ __('main.download') }}</a>
                                @endif

                                {{-- Гостям просмотр архива закрыт, кнопку не показываем --}}
                                @if ($file->extension === 'zip' && auth()->check())
                                    <a class="btn btn-outline-primary" href="{{ route('downs.zip', ['id' => $down->id, 'fid' => $file->id]) }}"><i class="fa fa-folder-open"></i> {{ __('load::loads.view_archive') }}</a>
                                @endif
                            </div>
                        @else
                            <i class="fa fa-download"></i> {{ __('main.file_not_found') }}
                        @endif
                    </div>
                @endforeach

                @if ($down->links && $allowDownload)
                    @foreach ($down->links as $linkId => $link)
                        <div class="media-file mb-3">
                            <div class="mb-2">
                                <i class="fa fa-link"></i>
                                <b>{{ basename($link) }}</b>
                            </div>
                            <a class="btn btn-success" href="{{ route('downs.download-link', ['id' => $down->id, 'lid' => $linkId]) }}"><i class="fa fa-download"></i> {{ __('main.download') }}</a>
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
        <i class="fa fa-comment"></i> {{ __('main.comments') }}: <span class="badge bg-adaptive">{{ $down->count_comments }}</span>

        <div class="my-2 d-flex align-items-center gap-1">{{ __('main.rating') }}:
            @include('app/_rating', ['model' => $down, 'vote' => $down->poll?->vote])
        </div>

        {{ __('main.downloads') }}: <b>{{ $down->loads }}</b><br>
        {{ __('main.author') }}: {{ $down->user->getProfile() }} <small class="section-date text-muted fst-italic">{{ dateFixed($down->created_at) }}</small>

        @if ($sales)
            <br>{{ __('load::loads.sales') }}: <b>{{ $sales['count'] }}</b>, {{ __('load::loads.sales_income') }}: <b>{{ plural($sales['income'], setting('moneyname')) }}</b>
        @endif

        {{-- Проверенную загрузку автор не правит, но цену поставить может; кому открыта правка, меняет её там.
             Одни картинки не продаются, но оставшуюся у них цену надо дать убрать --}}
        @if (! auth()->user()?->can('update', $down) && ($down->price || $down->hasPaidContent()))
            @can('price', $down)
                @include('load::downs/_author_price')
            @endcan
        @endif

        @hook('postEnd', $down)

        @hook('share', ['url' => $down->getViewUrl(), 'title' => $down->title])
    </div>
    </div>

    <div class="section mb-3 shadow p-0 overflow-hidden" id="comments">
        <div class="px-3 py-2">
            <h5 class="mb-0"><i class="fa-regular fa-comment"></i> {{ __('main.comments') }}</h5>
        </div>
        <div class="px-3">
            @include('app/_comment_form', [
                'action' => route('downs.add-comment', ['id' => $down->id]),
                'closed' => $down->closed,
            ])

            @foreach ($comments as $comment)
                @include('app/_comment_item', ['action' => route('downs.add-comment', ['id' => $down->id]), 'closed' => $down->closed, 'ownerId' => $down->user_id])
            @endforeach
        </div>
    </div>
@stop

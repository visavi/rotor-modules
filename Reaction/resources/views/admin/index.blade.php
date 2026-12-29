@extends('layout')

@section('title', __('reaction::reaction.title'))

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.index') }}">{{ __('index.panel') }}</a></li>
            <li class="breadcrumb-item"><a href="{{ route('admin.modules.index') }}">{{ __('index.modules') }}</a></li>
            <li class="breadcrumb-item active">{{ __('reaction::reaction.title') }}</li>
        </ol>
    </nav>
@stop

@section('content')
    @if ($reactions->isNotEmpty())
        <form action="{{ route('reaction.admin.update') }}" method="post" class="section mb-3 shadow">
            @csrf
            @method('PUT')
            <p class="text-muted">{{ __('reaction::reaction.sort_help') }}</p>

            {{-- Порядок собирает Sortable; без JS отправится порядок, отрисованный сервером --}}
            <input type="hidden" name="order" id="reactions-order" value="{{ $reactions->pluck('id')->implode(',') }}">

            <div data-sortable data-sortable-target="#reactions-order">
                @foreach ($reactions as $reaction)
                    @php $key = 'items.' . $reaction->id; $name = 'items[' . $reaction->id . ']'; @endphp
                    <div class="sortable-row" data-key="{{ $reaction->id }}">
                        <span class="sortable-handle text-muted px-2" data-sortable-handle title="{{ __('reaction::reaction.sort_drag') }}"><i class="fas fa-grip-vertical"></i></span>

                        <div class="{{ hasError($key . '.emoji') }}" style="width: 4.5rem">
                            <input class="form-control text-center" name="{{ $name }}[emoji]" maxlength="32" value="{{ old($key . '.emoji', $reaction->emoji) }}" aria-label="{{ __('reaction::reaction.emoji') }}" title="{{ __('reaction::reaction.emoji') }}" required>
                            <div class="invalid-feedback">{{ textError($key . '.emoji') }}</div>
                        </div>

                        <div class="{{ hasError($key . '.price') }}" style="width: 7rem">
                            <input type="number" class="form-control" name="{{ $name }}[price]" min="0" max="1000000" value="{{ old($key . '.price', $reaction->price) }}" aria-label="{{ __('reaction::reaction.price') }}" title="{{ __('reaction::reaction.price') }}" required>
                            <div class="invalid-feedback">{{ textError($key . '.price') }}</div>
                        </div>

                        <div class="form-check mb-0 ms-auto">
                            <input type="hidden" name="{{ $name }}[active]" value="0">
                            <input type="checkbox" class="form-check-input" name="{{ $name }}[active]" value="1" aria-label="{{ __('reaction::reaction.active') }}" title="{{ __('reaction::reaction.active') }}" @checked(old($key . '.active', $reaction->active))>
                        </div>

                        <button type="button" class="btn btn-link link-secondary p-1" data-ajax data-ajax-url="{{ route('reaction.admin.delete', ['id' => $reaction->id]) }}" data-ajax-method="delete" data-ajax-remove=".sortable-row" data-ajax-confirm="{{ __('reaction::reaction.confirm_delete') }}" title="{{ __('main.delete') }}"><i class="fas fa-times"></i></button>
                    </div>
                @endforeach
            </div>

            <button class="btn btn-primary mt-3">{{ __('main.save') }}</button>
        </form>
    @else
        {{ showError(__('reaction::reaction.empty')) }}
    @endif

    <form action="{{ route('reaction.admin.store') }}" method="post" class="section mb-3 shadow">
        @csrf
        <h5>{{ __('reaction::reaction.new') }}</h5>
        <div class="mb-3{{ hasError('emoji') }}">
            <label for="emoji" class="form-label">{{ __('reaction::reaction.emoji') }}:</label>
            <input class="form-control" id="emoji" name="emoji" maxlength="32" value="{{ old('emoji') }}" required>
            <div class="invalid-feedback">{{ textError('emoji') }}</div>
        </div>
        <div class="mb-3{{ hasError('price') }}">
            <label for="price" class="form-label">{{ __('reaction::reaction.price') }}:</label>
            <input type="number" class="form-control" id="price" name="price" min="0" max="1000000" value="{{ old('price', 0) }}" required>
            <div class="invalid-feedback">{{ textError('price') }}</div>
            <div class="form-text">{{ __('reaction::reaction.price_hint') }}</div>
        </div>
        <button class="btn btn-success">{{ __('reaction::reaction.add_button') }}</button>
    </form>

    <a href="{{ route('reaction.settings') }}"><i class="fas fa-cog"></i> {{ __('reaction::reaction.settings') }}</a>
@stop

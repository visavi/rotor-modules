@php
    $type = $post->getMorphClass();
    $chip = 'btn btn-sm rounded-pill border d-inline-flex align-items-center gap-1 py-0 px-2 ';
    $canReact = auth()->check() && auth()->id() !== $post->user_id;
    // Выключены все — палитра была бы пустой
    $canAdd = $canReact && in_array(true, array_column($catalog, 'active'), true);
@endphp
{{-- После клика сервер отдаёт этот же блок целиком, клиент подменяет его по .js-reactions.
     type="button" обязателен: в теме форума записи стоят внутри формы модератора --}}
@if ($visible || $canAdd)
<div class="js-reactions d-flex flex-wrap align-items-stretch gap-1 my-2">
    @foreach ($visible as $id => $vote)
        @include('reaction::_chip')
    @endforeach

    @if ($hidden)
        <button type="button" class="{{ $chip }}bg-body-tertiary text-body" data-bs-toggle="collapse" data-bs-target="#reactions-{{ $type }}-{{ $post->getKey() }}" aria-expanded="false">{{ __('reaction::reaction.more', ['count' => count($hidden)]) }}</button>
    @endif

    @if ($canAdd)
        <div class="dropdown">
            <button type="button" class="{{ $chip }}bg-body-tertiary text-body" data-reaction-open data-type="{{ $type }}" data-id="{{ $post->getKey() }}" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="{{ __('reaction::reaction.add') }}" title="{{ __('reaction::reaction.add') }}"><svg class="fs-5" width="1em" height="1.5em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M19.9 11.6A9 9 0 1 1 12.4 4.1M8 11h.01M14 11h.01M7.5 15.5a4.5 4.5 0 0 0 7 0M19 2v6M16 5h6"/></svg></button>
        </div>
    @endif

    @if ($hidden)
        <div class="collapse w-100" id="reactions-{{ $type }}-{{ $post->getKey() }}">
            <div class="d-flex flex-wrap gap-1">
                @foreach ($hidden as $id => $vote)
                    @include('reaction::_chip')
                @endforeach
            </div>
        </div>
    @endif
</div>
@endif

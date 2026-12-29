@php
    $reaction = $catalog[$id];
    $class = $chip . ($vote['mine'] ? 'bg-primary bg-opacity-25 border-primary text-primary-emphasis' : 'bg-body-tertiary text-body');
@endphp
@if ($canReact && ($vote['mine'] || $reaction['active']))
    <button type="button" class="{{ $class }}" data-ajax data-ajax-url="{{ route('reaction.react') }}" data-ajax-replace=".js-reactions" data-ajax-swap="outer" data-type="{{ $type }}" data-id="{{ $post->getKey() }}" data-reaction="{{ $id }}" data-price="{{ $reaction['price'] }}"
        @if ($vote['mine'])
            data-remove="1"
            @if ($reaction['price']) data-ajax-confirm="{{ __('reaction::reaction.confirm_remove') }}" @endif
        @elseif ($reaction['price'])
            data-ajax-confirm="{{ __('reaction::reaction.confirm_pay', ['emoji' => $reaction['emoji'], 'money' => plural($reaction['price'], setting('moneyname'))]) }}"
        @endif
    ><span class="fs-5">{{ $reaction['emoji'] }}</span> {{ formatShortNum($vote['count']) }}</button>
@else
    <span class="{{ $class }} pe-none"><span class="fs-5">{{ $reaction['emoji'] }}</span> {{ formatShortNum($vote['count']) }}</span>
@endif

@php
    $groups = collect(\Modules\Reaction\Models\Reaction::catalog())->where('active', true)->partition('price', 0);
    $money = auth()->user()->money;
@endphp
{{-- Палитра одна на страницу: копия встаёт к кнопке записи при первом открытии --}}
<template id="reaction-palette">
    <div class="dropdown-menu rounded-2 shadow overflow-hidden p-0" style="width: 270px; max-width: 95vw">
        {{-- Прокрутка внутри: у самого окна полоса срезала бы скруглённые углы --}}
        <div class="overflow-auto p-2" style="max-height: 80vh; scrollbar-width: thin">
            @foreach ($groups as $reactions)
                @if ($reactions->isNotEmpty())
                    @if ($loop->last)
                        <div class="small text-muted mt-1 px-1">{{ __('reaction::reaction.paid_group') }}</div>
                    @endif
                    <div class="d-flex flex-wrap">
                        @foreach ($reactions as $reaction)
                            <button type="button" class="btn border-0 p-1 lh-sm" style="width: 20%" data-ajax data-ajax-url="{{ route('reaction.react') }}" data-ajax-replace=".js-reactions" data-ajax-swap="outer" data-reaction="{{ $reaction['id'] }}" data-price="{{ $reaction['price'] }}"
                                @if ($reaction['price'])
                                    data-ajax-confirm="{{ __('reaction::reaction.confirm_pay', ['emoji' => $reaction['emoji'], 'money' => plural($reaction['price'], setting('moneyname'))]) }}"
                                    @disabled($money < $reaction['price'])
                                @endif
                            >
                                <span class="fs-3">{{ $reaction['emoji'] }}</span>
                                @if ($reaction['price'])
                                    <span class="d-block small text-muted">{{ formatShortNum($reaction['price']) }}</span>
                                @endif
                            </button>
                        @endforeach
                    </div>
                @endif
            @endforeach
        </div>
    </div>
</template>
<script>
    // На погружении: меню должно стоять рядом с кнопкой раньше, чем его станет искать Bootstrap
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-reaction-open]')
        if (!button || button.nextElementSibling) return

        button.after(document.getElementById('reaction-palette').content.cloneNode(true))
        button.nextElementSibling.querySelectorAll('[data-reaction]').forEach((item) => {
            item.dataset.type = button.dataset.type
            item.dataset.id = button.dataset.id
        })
    }, true)
</script>

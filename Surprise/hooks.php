<?php

use App\Support\Hook;
use Modules\Surprise\Models\Surprise;
use Modules\Surprise\Support\Season;

Hook::add('navbarStart', static function () {
    $user = auth()->user();

    if (! $user || ! $user->isActive()) {
        return null;
    }

    if (! Season::isOpen()) {
        return null;
    }

    $received = Surprise::query()
        ->where('user_id', $user->id)
        ->where('year', Season::year())
        ->exists();

    // Цвет не задаём: у каждой темы своя шапка, красный на ней терялся.
    // Пока подарок не получен, иконка пару раз качается при загрузке страницы
    $shake = $received ? '' : ' fa-shake" style="--fa-animation-iteration-count: 2; --fa-animation-delay: 1s';

    return '<li><a class="app-nav__item" href="' . route('surprise') . '" aria-label="' . __('surprise::surprise.title') . '"><i class="fa-solid fa-gift fa-lg' . $shake . '"></i></a></li>';
}, 10);

// Ссылка в навигации настроек админки
Hook::add('adminSettingsNav', static fn () => '<a class="nav-link" href="' . route('surprise.settings') . '">' . __('surprise::surprise.settings') . '</a>');

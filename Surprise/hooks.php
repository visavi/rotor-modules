<?php

use App\Support\Hook;
use Modules\Surprise\Support\Season;

Hook::add('navbarStart', static function () {
    $user = auth()->user();

    if (! $user || ! $user->isActive()) {
        return null;
    }

    if (! Season::isOpen()) {
        return null;
    }

    return '<li><a class="app-nav__item" href="' . route('surprise') . '" aria-label="' . __('surprise::surprise.title') . '"><i class="fa-solid fa-gift fa-lg text-danger"></i></a></li>';
}, 10);

// Ссылка в навигации настроек админки
Hook::add('adminSettingsNav', static fn () => '<a class="nav-link" href="' . route('surprise.settings') . '">' . __('surprise::surprise.settings') . '</a>');

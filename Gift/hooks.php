<?php

use App\Models\User;
use App\Services\DashboardService;
use App\Support\Hook;
use App\Support\Registry;
use Modules\Gift\Models\GiftsUser;

// Добавляем ссылку на подарки в меню сайта
Hook::add('sidebarMenu', static fn () => '<li>
        <a class="menu-item' . (request()->is('gifts*') ? ' active' : '') . '" href="/gifts">
            <i class="menu-icon fas fa-gift"></i>
            <span class="menu-label">Подарки</span>
        </a>
    </li>');

// Добавляем ссылку на мои подарки в личный кабинет
Hook::add('userActionMiddle', static function ($user) {
    return view('components.profile.action', [
        'icon'  => 'fas fa-gift',
        'label' => 'Подарки',
        'url'   => '/gifts/' . $user->login,
        'badge' => GiftsUser::query()->where('user_id', $user->id)->count(),
    ])->render();
});

// Добавляем ссылку на отправку подарка пользователю
Hook::add('userNotPersonalStart', static fn ($user) => view('components.profile.action', [
    'icon'  => 'fas fa-gift',
    'label' => __('gift::gifts.send_gift'),
    'url'   => '/gifts?user=' . $user->login,
])->render());

// Подарок можно отправить прямо из переписки
Hook::add('messageActions', static fn ($user) => view('components.profile.action', [
    'icon'  => 'fas fa-gift',
    'label' => __('gift::gifts.send_gift'),
    'url'   => '/gifts?user=' . $user->login,
])->render());

// Ссылка в навигации настроек админки
Hook::add('adminSettingsNav', static fn () => '<a class="nav-link" href="' . route('gift.settings') . '">' . __('gift::gifts.settings') . '</a>');

// Плитка в админке: страница с ценами открыта только боссу
Hook::add('adminBlockBoss', static fn () => '<div class="col">
    <a href="' . route('admin.gifts.index') . '" class="app-tile">
        <div class="app-tile-icon" style="background:#d63384"><i class="fas fa-gift"></i></div>
        <div class="app-tile-label">' . __('gift::gifts.title') . '</div>
    </a>
</div>');

// Виджет подарков на главной админки. Уровень — как у страницы, на которую он ведёт
Registry::widget('gifts', static fn (int $days): array => [
    'label' => __('gift::gifts.title'),
    'icon'  => 'fas fa-gift',
    'color' => '#d63384',
    'type'  => 'bar',
    'url'   => route('admin.gifts.index'),
    'level' => User::BOSS,
    ...DashboardService::trend(GiftsUser::query(), $days),
]);

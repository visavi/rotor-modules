<?php

use App\Models\User;
use App\Support\Hook;
use App\Support\Registry;
use Illuminate\Http\Request;
use Illuminate\Validation\Validator;
use Modules\NewYear\Models\NewYearHat;
use Modules\NewYear\Support\NewYear;

// Стили, скрипт и его настройки. Вне сезона на страницах ничего нет
Hook::add('head', static function (): ?string {
    if (! NewYear::effects()) {
        return null;
    }

    return view('new_year::_head', [
        'config'  => NewYear::config(),
        'version' => NewYear::assetVersion(),
    ])->render();
});

// Кнопка, которой посетитель выключает анимацию
Hook::add('navbarStart', static fn (): ?string => NewYear::hasAnimation()
    ? view('new_year::_toggle')->render()
    : null);

// Отсчёт и поздравление — только на главной, заполняет их скрипт
Hook::add('contentStart', static fn (): ?string => NewYear::isEnabled('countdown') && request()->routeIs('home')
    ? '<div class="ny-countdown" data-new-year-countdown hidden></div>'
    : null);

// Выбор шапки в настройках пользователя
Hook::add('settingsFields', static fn (User $user): ?string => NewYear::isEnabled('avatars')
    ? view('new_year::_hat', ['hat' => NewYearHat::of($user)])->render()
    : null);

Registry::onSettingsValidate(static function (User $user, Request $request, Validator $validator): void {
    if ($request->has('new_year_hat') && ! in_array($request->input('new_year_hat'), NewYearHat::HATS, true)) {
        $validator->errors()->add('new_year_hat', __('new_year::new_year.hat_invalid'));
    }
});

// Без поля в запросе (не сезон или API-клиент) выбор не трогается
Registry::onSettingsSave(static function (User $user, Request $request): void {
    if ($request->has('new_year_hat')) {
        NewYearHat::choose($user, $request->input('new_year_hat'));
    }
});

Registry::onDeleteUser(static function (User $user): void {
    NewYearHat::choose($user, NewYearHat::DEFAULT);
});

// Ссылка в навигации настроек админки
Hook::add('adminSettingsNav', static fn () => '<a class="nav-link" href="' . route('new-year.settings') . '">' . __('new_year::new_year.settings') . '</a>');

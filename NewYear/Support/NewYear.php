<?php

declare(strict_types=1);

namespace Modules\NewYear\Support;

use Modules\NewYear\Models\NewYearHat;

class NewYear
{
    /**
     * Эффекты: у каждого своя настройка new_year_<имя>
     */
    public const array EFFECTS = ['snow', 'logo', 'avatars', 'garland', 'countdown', 'fireworks', 'snowdrift'];

    /**
     * Эффекты, которые посетитель может выключить кнопкой
     */
    private const array ANIMATED = ['snow', 'garland', 'fireworks'];

    /**
     * Идёт ли сезон украшений: обе даты входят, период может переходить через год
     */
    public static function isSeason(): bool
    {
        $from = self::settingDate('new_year_from');
        $to = self::settingDate('new_year_to');

        if ($from === null || $to === null) {
            return false;
        }

        $today = now()->format('m-d');

        return $from <= $to
            ? $today >= $from && $today <= $to
            : $today >= $from || $today <= $to;
    }

    /**
     * Включённые эффекты, вне сезона пусто
     *
     * @return list<string>
     */
    public static function effects(): array
    {
        if (! self::isSeason()) {
            return [];
        }

        return array_values(array_filter(self::EFFECTS, static fn (string $effect): bool => (bool) setting('new_year_' . $effect)));
    }

    /**
     * Работает ли эффект сейчас
     */
    public static function isEnabled(string $effect): bool
    {
        return in_array($effect, self::effects(), true);
    }

    /**
     * Есть ли что выключать посетителю
     */
    public static function hasAnimation(): bool
    {
        return array_intersect(self::ANIMATED, self::effects()) !== [];
    }

    /**
     * Данные для скрипта
     *
     * @return array<string, mixed>
     */
    public static function config(): array
    {
        $config = ['effects' => self::effects()];

        if (self::isEnabled('avatars')) {
            // Объект и для пустого списка, логин своего аватара в боковом меню
            $config['hats'] = (object) NewYearHat::byLogin();
            $config['login'] = mb_strtolower((string) auth()->user()?->login);
        }

        if (self::isEnabled('countdown')) {
            $config['texts'] = [
                'left'     => __('new_year::new_year.left'),
                'days'     => __('new_year::new_year.days'),
                'greeting' => __('new_year::new_year.greeting'),
            ];
        }

        return $config;
    }

    /**
     * Метка версии файлов для сброса кеша браузера
     */
    public static function assetVersion(): int
    {
        $path = base_path('modules/NewYear/resources/assets/');

        return max((int) @filemtime($path . 'js/new-year.js'), (int) @filemtime($path . 'css/new-year.css'));
    }

    /**
     * Дата «дд.мм» в виде «мм-дд» для сравнения или null, если такой даты нет
     */
    public static function monthDay(string $date): ?string
    {
        if (! preg_match('/^(\d{2})\.(\d{2})$/D', $date, $match)) {
            return null;
        }

        // Високосный год: 29.02 допустимо
        return checkdate((int) $match[2], (int) $match[1], 2024) ? $match[2] . '-' . $match[1] : null;
    }

    /**
     * Дата из настроек: ядро отдаёт «01.01» числом 1.01, а «20.10» — числом 20.1
     */
    private static function settingDate(string $name): ?string
    {
        $date = setting($name);

        return self::monthDay(is_numeric($date) ? sprintf('%05.2F', $date) : (string) $date);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Privacy\Support;

/**
 * Плашка о cookie: режим выбирает владелец, ответ посетителя хранит его браузер
 */
class CookieBanner
{
    public const string OFF = 'off';

    /** Только сообщает, ничего не блокирует */
    public const string NOTICE = 'notice';

    /** Код в <template data-cookie-consent> ждёт кнопки «Принять» */
    public const string CHOICE = 'choice';

    public const array MODES = [self::OFF, self::NOTICE, self::CHOICE];

    public static function mode(): string
    {
        return (string) (setting('privacy_cookie_mode') ?? self::OFF);
    }

    /**
     * Текст владельца, а пока он его не менял — стандартный на языке посетителя
     */
    public static function text(): string
    {
        return (string) (setting('privacy_cookie_text') ?? __('privacy::privacy.cookie_text'));
    }

    /**
     * Посетитель выбирает сам, значит, должен иметь возможность передумать
     */
    public static function hasChoice(): bool
    {
        return self::mode() === self::CHOICE;
    }
}

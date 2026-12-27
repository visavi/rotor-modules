<?php

declare(strict_types=1);

namespace Modules\Surprise\Support;

class Season
{
    /**
     * Год, который встречаем: со второй половины года — уже следующий.
     * От дат в настройках не зависит, иначе их правка давала бы второй подарок
     */
    public static function year(): int
    {
        return now()->year + (now()->month > 6 ? 1 : 0);
    }

    /**
     * Открыта ли страница с подарком: обе даты входят, период может переходить через год
     */
    public static function isOpen(): bool
    {
        $from = self::monthDay(self::date('surprise_from'));
        $to = self::monthDay(self::date('surprise_to'));

        if ($from === null || $to === null) {
            return false;
        }

        $today = now()->format('m-d');

        return $from <= $to
            ? $today >= $from && $today <= $to
            : $today >= $from || $today <= $to;
    }

    /**
     * Поздравление: до полуночи 31 декабря — с наступающим
     */
    public static function greeting(): string
    {
        $year = self::year();

        return __('surprise::surprise.' . (now()->year < $year ? 'greeting_before' : 'greeting'), ['year' => $year]);
    }

    /**
     * Дата «дд.мм» из настроек: ядро отдаёт «05.01» числом 5.01, а «20.10» — числом 20.1
     */
    public static function date(string $name): string
    {
        $date = setting($name);

        return is_numeric($date) ? sprintf('%05.2F', $date) : (string) $date;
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
}

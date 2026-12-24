<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\HtmlString;

if (! function_exists('getCurrencyCourses')) {
    /**
     * Курсы ЦБ, обновляются раз в час, после сбоя — через пять минут
     *
     * Вынесено из вывода отдельно: те же данные отдаёт /api/currency
     */
    function getCurrencyCourses(): ?array
    {
        $courses = Cache::get('currency');

        if (! is_array($courses)) {
            try {
                $courses = Http::timeout(3)
                    ->get('https://www.cbr-xml-daily.ru/daily_json.js')
                    ->json();
            } catch (Exception) {
                $courses = null;
            }

            $courses = is_array($courses) ? $courses : [];
            // Сбой тоже запоминается, иначе каждая страница ждала бы ответа до трёх секунд
            Cache::put('currency', $courses, empty($courses['Valute']) ? 300 : 3600);
        }

        // Виджет стоит на всех страницах: неполный ответ чужого сервиса ронял бы весь сайт
        $valutes = array_filter(
            is_array($courses['Valute'] ?? null) ? $courses['Valute'] : [],
            static fn (mixed $valute) => is_array($valute)
                && is_string($valute['Name'] ?? null)
                && is_numeric($valute['Nominal'] ?? null)
                && is_numeric($valute['Value'] ?? null)
                && is_numeric($valute['Previous'] ?? null),
        );

        if (! $valutes || ! is_string($courses['Date'] ?? null) || strtotime($courses['Date']) === false) {
            return null;
        }

        return ['Date' => $courses['Date'], 'Valute' => $valutes];
    }
}

if (! function_exists('getCurrencyRates')) {
    function getCurrencyRates(): HtmlString
    {
        $courses = getCurrencyCourses();

        return new HtmlString(view('currency::_rates', compact('courses'))->render());
    }
}

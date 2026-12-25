<?php

declare(strict_types=1);

namespace Modules\NewYear\Http\Controllers\Admin;

use App\Http\Controllers\Admin\ModuleSettingController;
use Closure;
use Modules\NewYear\Support\NewYear;

class NewYearSettingController extends ModuleSettingController
{
    protected string $view = 'new_year::admin/settings/_new_year';

    protected string $route = 'new-year.settings';

    /**
     * Правила настроек: сохраняются только перечисленные здесь ключи
     */
    protected function rules(): array
    {
        $date = static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || NewYear::monthDay($value) === null) {
                $fail(__('new_year::new_year.date_invalid'));
            }
        };

        $rules = [
            'sets.new_year_from' => ['required', $date],
            'sets.new_year_to'   => ['required', $date],
        ];

        foreach (NewYear::EFFECTS as $effect) {
            $rules['sets.new_year_' . $effect] = ['boolean'];
        }

        return $rules;
    }
}

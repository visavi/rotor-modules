<?php

declare(strict_types=1);

namespace Modules\Surprise\Http\Controllers\Admin;

use App\Http\Controllers\Admin\ModuleSettingController;
use Closure;
use Modules\Surprise\Support\Season;

class SurpriseSettingController extends ModuleSettingController
{
    protected string $view = 'surprise::admin/settings/_surprise';

    protected string $route = 'surprise.settings';

    /**
     * Правила настроек: сохраняются только перечисленные здесь ключи
     */
    protected function rules(): array
    {
        $date = static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || Season::monthDay($value) === null) {
                $fail(__('surprise::surprise.date_invalid'));
            }
        };

        return [
            'sets.surprise_from' => ['required', $date],
            'sets.surprise_to'   => ['required', $date],
        ];
    }
}

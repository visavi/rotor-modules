<?php

declare(strict_types=1);

namespace Modules\Reaction\Http\Controllers\Admin;

use App\Http\Controllers\Admin\ModuleSettingController;

class ReactionSettingController extends ModuleSettingController
{
    protected string $view = 'reaction::admin/settings/_reaction';

    protected string $route = 'reaction.settings';

    protected function rules(): array
    {
        return [
            'sets.reaction_author_percent' => ['required', 'integer', 'min:0', 'max:100'],
        ];
    }
}

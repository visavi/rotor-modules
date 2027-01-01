<?php

declare(strict_types=1);

namespace Modules\Privacy\Http\Controllers\Admin;

use App\Http\Controllers\Admin\ModuleSettingController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Privacy\Support\CookieBanner;

class CookieSettingController extends ModuleSettingController
{
    protected string $view = 'privacy::admin/cookies';

    protected string $route = 'privacy.admin.cookies';

    /**
     * Стандартный текст не сохраняется: записанный, он перестал бы переводиться на язык посетителя
     */
    public function update(Request $request): RedirectResponse
    {
        if ($request->input('sets.privacy_cookie_text') === __('privacy::privacy.cookie_text')) {
            $request->merge(['sets' => [...$request->input('sets'), 'privacy_cookie_text' => '']]);
        }

        return parent::update($request);
    }

    protected function rules(): array
    {
        return [
            'sets.privacy_cookie_mode' => ['required', Rule::in(CookieBanner::MODES)],
            'sets.privacy_cookie_text' => ['nullable', 'string', 'max:255'],
        ];
    }
}

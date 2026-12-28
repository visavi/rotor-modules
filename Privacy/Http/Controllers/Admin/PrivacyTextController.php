<?php

declare(strict_types=1);

namespace Modules\Privacy\Http\Controllers\Admin;

use App\Http\Controllers\Admin\AdminController;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Modules\Privacy\Http\Requests\PrivacyTextRequest;
use Modules\Privacy\Models\PrivacyText;

class PrivacyTextController extends AdminController
{
    /**
     * Редактор согласия и список его версий
     */
    public function index(): View
    {
        $current = PrivacyText::current()->loadCount('consents');

        $versions = PrivacyText::query()
            ->where('type', PrivacyText::TYPE_CONSENT)
            ->withCount('consents')
            ->orderByDesc('id')
            ->paginate(20);

        return view('privacy::admin/index', compact('current', 'versions'));
    }

    /**
     * Сохранение согласия
     *
     * Версию, на которую уже соглашались, менять нельзя: изменённый текст становится новой версией.
     * Версия без согласий правится на месте, иначе заполнение шаблона всегда давало бы версию 2
     */
    public function store(PrivacyTextRequest $request): RedirectResponse
    {
        $current = PrivacyText::current();
        $version = new PrivacyText(['type' => PrivacyText::TYPE_CONSENT, 'text' => $request->validated('text'), 'created_at' => now()]);

        // Сравнение уже очищенного текста: пересохранение без правок не плодит версий
        if ($version->sameTextAs($current)) {
            return redirect()->route('privacy.admin.index')
                ->with('info', __('privacy::privacy.text_unchanged'));
        }

        if (! $current->consents()->exists()) {
            $version = $current->fill(['text' => $request->validated('text'), 'created_at' => now()]);
        }

        $version->save();

        return redirect()->route('privacy.admin.index')
            ->with('success', __('privacy::privacy.version_saved', ['id' => $version->number()]));
    }

    /**
     * Редактор политики
     */
    public function policy(): View
    {
        $policy = PrivacyText::policy();

        return view('privacy::admin/policy', compact('policy'));
    }

    /**
     * Сохранение политики: дата редакции меняется, только если изменился текст
     */
    public function storePolicy(PrivacyTextRequest $request): RedirectResponse
    {
        $policy = PrivacyText::policy();
        $edited = new PrivacyText(['text' => $request->validated('text')]);

        if (! $edited->sameTextAs($policy)) {
            $policy->update(['text' => $request->validated('text'), 'created_at' => now()]);
        }

        return redirect()->route('privacy.admin.policy')
            ->with('success', __('privacy::privacy.policy_saved'));
    }

    /**
     * Текст старой версии: на что соглашались пользователи до правки
     */
    public function show(int $id): View
    {
        $version = PrivacyText::query()
            ->where('type', PrivacyText::TYPE_CONSENT)
            ->withCount('consents')
            ->findOrFail($id);

        return view('privacy::admin/show', compact('version'));
    }
}

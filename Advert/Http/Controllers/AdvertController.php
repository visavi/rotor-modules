<?php

declare(strict_types=1);

namespace Modules\Advert\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Advert\Http\Requests\AdvertPurchaseRequest;
use Modules\Advert\Http\Requests\AdvertUpdateRequest;
use Modules\Advert\Models\Advert;

class AdvertController extends Controller
{
    /**
     * Главная страница
     */
    public function index(): View
    {
        $this->checkOpen();

        $adverts = Advert::query()
            ->where('type', Advert::TYPE_USER)
            ->where('deleted_at', '>', now())
            ->orderByDesc('deleted_at')
            ->orderByDesc('id')
            ->with('user')
            ->paginate(setting('rekuserpost'));

        return view('advert::adverts/index', compact('adverts'));
    }

    /**
     * Покупка рекламы
     */
    public function create(): View
    {
        $this->checkCanBuy();

        return view('advert::adverts/create');
    }

    /**
     * Оплата и размещение ссылки
     *
     * Баланс проверяется ещё раз при списании: два одновременных запроса
     * проходят проверку оба, и без условия баланс ушёл бы в минус
     */
    public function store(AdvertPurchaseRequest $request, #[CurrentUser] User $user): RedirectResponse
    {
        $this->checkCanBuy();

        $price = $request->price();

        DB::transaction(static function () use ($request, $user, $price) {
            if (! $user->chargeMoney($price)) {
                throw ValidationException::withMessages(['money' => __('advert::adverts.advert_not_money')]);
            }

            Advert::query()->create($request->advertFields() + [
                'type'       => Advert::TYPE_USER,
                'user_id'    => $user->id,
                'deleted_at' => now()->addHours((int) setting('rekusertime')),
            ]);
        });

        return redirect('adverts')
            ->with('success', __('advert::adverts.advert_success_posted'));
    }

    /**
     * Редактирование своей ссылки
     */
    public function edit(int $id): View
    {
        $this->checkOpen();

        $link = $this->findOwnLink($id);

        return view('advert::adverts/edit', compact('link'));
    }

    /**
     * Сохранение своей ссылки: срок показа не продлевается
     */
    public function update(int $id, AdvertUpdateRequest $request): RedirectResponse
    {
        $this->checkOpen();

        $link = $this->findOwnLink($id);

        $link->update($request->fieldsFor($link));

        return redirect('adverts')
            ->with('success', __('main.record_changed_success'));
    }

    /**
     * Действующая ссылка текущего пользователя
     */
    private function findOwnLink(int $id): Advert
    {
        return Advert::query()
            ->where('type', Advert::TYPE_USER)
            ->where('user_id', auth()->id())
            ->where('deleted_at', '>', now())
            ->findOrFail($id);
    }

    /**
     * Раздел включается настройкой
     */
    private function checkOpen(): void
    {
        if (! setting('rekuseractive')) {
            abort(403, __('advert::adverts.advert_closed'));
        }
    }

    /**
     * Купить ссылку можно, набрав порог баллов, и только одну за раз
     */
    private function checkCanBuy(): void
    {
        $this->checkOpen();

        if (auth()->user()?->point < setting('rekuserpoint')) {
            abort(403, __('advert::adverts.advert_point', ['point' => plural((int) setting('rekuserpoint'), setting('scorename'))]));
        }

        Advert::query()->where('type', Advert::TYPE_USER)->where('deleted_at', '<', now())->delete();

        $posted = Advert::query()
            ->where('type', Advert::TYPE_USER)
            ->where('user_id', auth()->id())
            ->exists();

        if ($posted) {
            abort(403, __('advert::adverts.advert_already_posted'));
        }
    }
}

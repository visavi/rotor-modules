<?php

declare(strict_types=1);

namespace Modules\Load\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Load\Models\Down;
use Modules\Load\Models\DownPurchase;

/**
 * Покупка платных загрузок — общая для сайта и API
 */
class DownPurchaseService
{
    /**
     * Купленные загрузки по пользователям: лента и списки спрашивают о каждой записи,
     * а запрос на всех один
     *
     * @var array<int, array<int, int>>
     */
    private array $purchased = [];

    /**
     * Купил ли пользователь загрузку
     */
    public function has(User $user, Down $down): bool
    {
        $this->purchased[$user->id] ??= DownPurchase::query()
            ->where('user_id', $user->id)
            ->pluck('down_id', 'down_id')
            ->all();

        return isset($this->purchased[$user->id][$down->id]);
    }

    /**
     * Списывает деньги с покупателя и начисляет автору за вычетом комиссии
     *
     * @param int $price цена, которую видел покупатель: если автор успел её поменять, списания не будет
     *
     * @throws ValidationException
     */
    public function buy(User $user, Down $down, int $price): DownPurchase
    {
        // Список мог устареть: покупка в соседней вкладке
        unset($this->purchased[$user->id]);

        // Сначала возраст: иначе заплатили бы за то, что не откроется
        if ($down->isAdultHidden()) {
            $this->fail('main.adult_denied');
        }

        if (! $down->isLocked($user)) {
            $this->fail('load::loads.purchase_not_needed');
        }

        $purchase = DB::transaction(function () use ($user, $down, $price) {
            // Блокировка выстраивает двойной клик и смену цены в очередь
            $current = Down::query()->lockForUpdate()->findOrFail($down->id);

            if ($current->price !== $price) {
                $this->fail('load::loads.purchase_price_changed');
            }

            if (DownPurchase::query()->where('user_id', $user->id)->where('down_id', $down->id)->exists()) {
                $this->fail('load::loads.purchase_not_needed');
            }

            if (! $user->chargeMoney($price)) {
                $this->fail('load::loads.purchase_not_money');
            }

            $fee = max(0, min(100, (int) setting('down_paid_fee')));
            $income = intdiv($price * (100 - $fee), 100);

            // Автора могли удалить: начислять некому
            if (! User::query()->whereKey($current->user_id)->increment('money', $income)) {
                $income = 0;
            }

            return DownPurchase::query()->create([
                'down_id'   => $down->id,
                'user_id'   => $user->id,
                'author_id' => $current->user_id,
                'price'     => $price,
                'income'    => $income,
            ]);
            // Двое покупают друг у друга одновременно — MySQL отменит одну из покупок, её надо повторить
        }, 3);

        unset($this->purchased[$user->id]);

        // После фиксации покупки: повтор или откат не должен оставить лишнее письмо
        User::query()->find($purchase->author_id)?->sendMessage(null, textNotice('down_purchase', [
            'login' => $user->login,
            'url'   => $down->getViewUrl(false),
            'title' => $down->title,
            'price' => plural($purchase->price, setting('moneyname')),
            'money' => plural($purchase->income, setting('moneyname')),
        ]));

        return $purchase;
    }

    /**
     * Число продаж загрузки и заработок автора
     *
     * @return array{count: int, income: int}
     */
    public function sales(Down $down): array
    {
        $query = DownPurchase::query()->where('down_id', $down->id);

        return [
            'count'  => (clone $query)->count(),
            'income' => (int) $query->sum('income'),
        ];
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['price' => __($message)]);
    }
}

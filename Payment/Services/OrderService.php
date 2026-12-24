<?php

declare(strict_types=1);

namespace Modules\Payment\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Modules\Payment\Models\Order;

class OrderService
{
    /**
     * Заказ по id платежа ЮКассы
     *
     * Без срока давности: оплату подтверждают и через несколько дней, деньги к этому времени уже списаны
     */
    public function findByPayment(string $paymentId): ?Order
    {
        return Order::query()->where('payment_id', $paymentId)->first();
    }

    /**
     * Заказ для страницы статуса: ссылка с токеном действует сутки
     */
    public function findByToken(string $token): ?Order
    {
        return Order::query()
            ->where('token', $token)
            ->where('created_at', '>', Date::now()->subDay())
            ->first();
    }

    /**
     * Упаковывает расчёт для формы оплаты
     *
     * json, а не serialize: строка возвращается от покупателя, и с известным APP_KEY
     * через неё внедрялись бы объекты
     */
    public function seal(array $data): string
    {
        return Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR));
    }

    /**
     * Распаковывает расчёт из формы оплаты
     */
    public function unseal(string $data): array
    {
        return json_decode(Crypt::decryptString($data), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Create order
     */
    public function createOrder(array $data): Order
    {
        return Order::query()->create([
            'user_id'     => auth()->id(),
            'type'        => $data['type'],
            'amount'      => $data['prices']['total'],
            'currency'    => config('payment.yookassa_currency'),
            'token'       => Str::random(32),
            'email'       => $data['email'],
            'description' => $data['description'],
            'data'        => $data,
        ]);
    }
}

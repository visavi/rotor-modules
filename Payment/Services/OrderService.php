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
     * Получает заказ по полю
     */
    public function getOrderByField(string $field, string $value): ?Order
    {
        return Order::query()
            ->where($field, $value)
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

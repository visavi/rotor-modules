<?php

declare(strict_types=1);

namespace Modules\Payment\Requests;

use App\Models\User;
use App\Rules\EmailRule;
use Modules\Payment\Services\PaymentService;

/**
 * Email для чека: без него ЮКасса платёж не создаст
 *
 * Берётся из профиля, форма спрашивает его, только если там пусто или адрес неверный.
 * Имя поля своё: на странице настроек есть форма смены email, ошибки попадали бы в неё
 */
trait ReceiptEmailTrait
{
    /**
     * Адрес, на который уйдёт чек
     */
    public function email(): string
    {
        return $this->profileEmail() ?? $this->string('receipt_email')->value();
    }

    /**
     * Правило поля, пустое — адрес взят из профиля
     */
    protected function emailRules(): array
    {
        return $this->profileEmail() ? [] : ['receipt_email' => ['required', new EmailRule(), 'max:100']];
    }

    private function profileEmail(): ?string
    {
        /** @var User|null $user */
        $user = auth()->user();

        return app(PaymentService::class)->getProfileEmail($user);
    }
}

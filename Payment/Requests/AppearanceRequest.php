<?php

declare(strict_types=1);

namespace Modules\Payment\Requests;

use Illuminate\Foundation\Http\Attributes\RedirectTo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\Payment\Models\Order;

/**
 * Покупка статуса или цвета ника: формат значения тот же, что при смене за монеты
 */
#[RedirectTo('settings#tab-appearance')]
class AppearanceRequest extends FormRequest
{
    use ReceiptEmailTrait;

    /**
     * Что покупают: status или color, совпадает с колонкой пользователя
     */
    public function type(): string
    {
        return (string) $this->route('type');
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $rules = [
            Order::TYPE_STATUS => ['required', 'string', 'between:3,25'],
            Order::TYPE_COLOR  => ['required', 'regex:/^#[a-f0-9]{6}$/i'],
        ];

        return [
            $this->type() => $rules[$this->type()],
            ...$this->emailRules(),
        ];
    }

    /**
     * Get the error messages for the defined validation rules.
     */
    public function messages(): array
    {
        return [
            Order::TYPE_STATUS => __('users.status_short_or_long'),
            Order::TYPE_COLOR  => __('validator.color'),
        ];
    }

    /**
     * Платить за то, что уже стоит, незачем, а забаненный статус не меняет
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $type = $this->type();
                $user = auth()->user() ?? abort(403);

                if ($validator->errors()->has($type)) {
                    return;
                }

                if ($type === Order::TYPE_STATUS && $user->isBanned()) {
                    $validator->errors()->add($type, __('users.status_changed_not_ban'));
                } elseif ($this->input($type) === $user->$type) {
                    $validator->errors()->add($type, __('users.' . $type . '_different'));
                }
            },
        ];
    }
}

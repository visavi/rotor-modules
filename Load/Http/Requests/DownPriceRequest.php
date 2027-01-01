<?php

declare(strict_types=1);

namespace Modules\Load\Http\Requests;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;
use Modules\Load\Models\Down;

/**
 * Цена своей загрузки: меняется и после проверки, когда остальные поля уже закрыты
 */
class DownPriceRequest extends FormRequest
{
    private ?Down $down = null;

    public function authorize(): Response
    {
        return Gate::inspect('price', $this->down());
    }

    public function rules(): array
    {
        return ['price' => self::priceRules()];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->integer('price') > 0 && ! $this->down()->hasPaidContent()) {
                    $validator->errors()->add('price', __('load::loads.price_only_images'));
                }
            },
        ];
    }

    /**
     * Общие правила цены, пустое поле — бесплатно
     */
    public static function priceRules(): array
    {
        return ['nullable', 'integer', 'min:0', 'max:' . (int) setting('down_price_max')];
    }

    /**
     * Загрузка из маршрута
     */
    public function down(): Down
    {
        return $this->down ??= Down::query()->findOrFail((int) $this->route('id'));
    }
}

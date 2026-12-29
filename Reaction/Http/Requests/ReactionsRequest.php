<?php

declare(strict_types=1);

namespace Modules\Reaction\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Набор реакций целиком
 */
class ReactionsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // Номера реакций через запятую в том порядке, в каком их расставили
            'order'          => ['required', 'string', 'regex:/^\d+(,\d+)*$/'],
            'items'          => ['required', 'array'],
            'items.*.emoji'  => ['required', 'string', 'max:32'],
            'items.*.price'  => ['required', 'integer', 'min:0', 'max:1000000'],
            'items.*.active' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'items.*.emoji'  => __('reaction::reaction.emoji'),
            'items.*.price'  => __('reaction::reaction.price'),
            'items.*.active' => __('reaction::reaction.active'),
        ];
    }
}

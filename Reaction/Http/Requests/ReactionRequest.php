<?php

declare(strict_types=1);

namespace Modules\Reaction\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Новая реакция
 */
class ReactionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'emoji' => ['required', 'string', 'max:32'],
            'price' => ['required', 'integer', 'min:0', 'max:1000000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'emoji' => __('reaction::reaction.emoji'),
            'price' => __('reaction::reaction.price'),
        ];
    }
}

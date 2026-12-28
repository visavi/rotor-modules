<?php

declare(strict_types=1);

namespace Modules\Privacy\Http\Requests;

use App\Rules\TextLengthRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Текст согласия или политики
 */
class PrivacyTextRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'text' => ['required', 'string', new TextLengthRule(1, 65000, 1_000_000)],
        ];
    }
}

<?php

namespace App\Http\Requests;

use App\Enums\ThreadKind;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class StoreNoteThreadRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', new Enum(ThreadKind::class)],
            'quote' => ['required', 'string', 'max:4000'],
            'prefix' => ['nullable', 'string', 'max:200'],
            'suffix' => ['nullable', 'string', 'max:200'],
            'position' => ['required', 'integer', 'min:0'],
            'question' => [Rule::requiredIf(fn (): bool => $this->enum('kind', ThreadKind::class) === ThreadKind::Ask), 'nullable', 'string', 'max:1000'],
            'automatic' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'quote.required' => 'Write something first, then ask about it.',
        ];
    }
}

<?php

namespace App\Http\Requests;

use App\Enums\ItemLocation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateItemRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'location' => ['sometimes', Rule::enum(ItemLocation::class)],
            'note' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'source_overview' => ['sometimes', 'array:capture,questions,follow_up'],
            'source_overview.*' => ['nullable', 'string', 'max:20000'],
        ];
    }
}

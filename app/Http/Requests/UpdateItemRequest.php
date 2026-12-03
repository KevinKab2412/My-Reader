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
            'location' => ['sometimes', Rule::enum(ItemLocation::class)->only(ItemLocation::library())],
            'note' => ['sometimes', 'nullable', 'string', 'max:20000'],
        ];
    }
}

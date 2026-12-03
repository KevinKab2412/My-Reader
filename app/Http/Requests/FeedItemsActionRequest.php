<?php

namespace App\Http\Requests;

use App\Enums\FeedItemAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FeedItemsActionRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::enum(FeedItemAction::class)],
            'scope' => ['required', 'in:all,selected'],
            'ids' => ['required_if:scope,selected', 'array'],
            'ids.*' => ['integer'],
        ];
    }
}

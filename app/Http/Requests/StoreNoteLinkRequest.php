<?php

namespace App\Http\Requests;

use App\Enums\NoteRelation;
use App\Enums\NoteType;
use App\Models\Note;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class StoreNoteLinkRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Note $note */
        $note = $this->route('note');

        return [
            'to_note_id' => [
                'required',
                'integer',
                Rule::notIn([$note->id]),
                Rule::exists('notes', 'id')->where('user_id', $this->user()?->id)->where('type', NoteType::Atomic->value),
            ],
            'relation' => ['required', new Enum(NoteRelation::class)],
            'reason' => [
                Rule::requiredIf(fn (): bool => $this->enum('relation', NoteRelation::class)?->isConnection() ?? false),
                'nullable',
                'string',
                'max:280',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'to_note_id.not_in' => 'A note can\'t link to itself.',
            'reason.required' => 'Say why, in one sentence.',
        ];
    }
}

<?php

namespace Database\Factories;

use App\Enums\ThreadKind;
use App\Models\Note;
use App\Models\NoteThread;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NoteThread>
 */
class NoteThreadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'note_id' => Note::factory(),
            'kind' => ThreadKind::Question,
            'quote' => fake()->sentence(),
            'prefix' => '',
            'suffix' => '',
            'position' => 0,
        ];
    }
}

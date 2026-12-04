<?php

namespace Database\Factories;

use App\Enums\NoteRelation;
use App\Models\Note;
use App\Models\NoteLink;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NoteLink>
 */
class NoteLinkFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'from_note_id' => Note::factory(),
            'to_note_id' => fn (array $attributes) => Note::factory()->state([
                'user_id' => Note::query()->whereKey($attributes['from_note_id'])->value('user_id'),
            ]),
            'relation' => NoteRelation::Supports,
            'reason' => fake()->sentence(),
        ];
    }

    public function relation(NoteRelation $relation): static
    {
        return $this->state(fn () => [
            'relation' => $relation,
            'reason' => $relation->isConnection() ? fake()->sentence() : null,
        ]);
    }
}

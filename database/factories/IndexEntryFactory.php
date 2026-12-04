<?php

namespace Database\Factories;

use App\Models\IndexEntry;
use App\Models\Note;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IndexEntry>
 */
class IndexEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'note_id' => fn (array $attributes) => Note::factory()->state(['user_id' => $attributes['user_id']]),
            'keyword' => ucfirst(fake()->unique()->word()),
        ];
    }
}

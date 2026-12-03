<?php

namespace Database\Factories;

use App\Models\Highlight;
use App\Models\Item;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Highlight>
 */
class HighlightFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'item_id' => Item::factory(),
            'quote' => fake()->sentence(),
            'prefix' => '',
            'suffix' => '',
            'position' => 0,
            'note' => null,
        ];
    }
}

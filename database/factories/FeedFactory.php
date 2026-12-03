<?php

namespace Database\Factories;

use App\Models\Feed;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Feed>
 */
class FeedFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => fake()->company(),
            'url' => fake()->unique()->url().'/feed.xml',
            'site_url' => fake()->url(),
            'is_youtube' => false,
            'last_fetched_at' => now(),
        ];
    }
}

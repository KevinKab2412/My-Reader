<?php

namespace Database\Factories;

use App\Enums\FetchStatus;
use App\Enums\ItemKind;
use App\Enums\ItemLocation;
use App\Enums\TranscriptStatus;
use App\Models\Feed;
use App\Models\Item;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Item>
 */
class ItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $paragraph = fake()->paragraph(6);

        return [
            'user_id' => User::factory(),
            'url' => fake()->unique()->url(),
            'kind' => ItemKind::Article,
            'location' => ItemLocation::Library,
            'fetch_status' => FetchStatus::Ready,
            'title' => fake()->sentence(),
            'excerpt' => Str::limit($paragraph, 200),
            'site_name' => fake()->domainName(),
            'published_at' => fake()->dateTimeBetween('-1 month'),
            'content_html' => '<p>'.$paragraph.'</p>',
            'has_full_content' => true,
            'word_count' => str_word_count($paragraph),
            'location_changed_at' => now(),
        ];
    }

    public function video(string $videoId = 'dQw4w9WgXcQ'): static
    {
        return $this->state(fn () => [
            'kind' => ItemKind::Video,
            'url' => 'https://www.youtube.com/watch?v='.$videoId,
            'video_id' => $videoId,
            'site_name' => 'YouTube',
            'content_html' => null,
            'transcript_status' => TranscriptStatus::Unavailable,
        ]);
    }

    public function fromFeed(Feed $feed): static
    {
        return $this->state(fn () => [
            'user_id' => $feed->user_id,
            'feed_id' => $feed->id,
            'guid' => fake()->uuid(),
            'location' => ItemLocation::Library,
            'site_name' => $feed->title,
        ]);
    }

    public function location(ItemLocation $location): static
    {
        return $this->state(fn () => ['location' => $location]);
    }
}

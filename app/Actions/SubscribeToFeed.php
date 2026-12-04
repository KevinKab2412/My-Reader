<?php

namespace App\Actions;

use App\Models\User;
use App\Services\Feeds\FeedDiscovery;
use App\Services\Feeds\FeedImporter;
use App\Services\Feeds\FeedNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Finds the feed behind what the user entered, follows it, and imports its latest entries into the library.
 */
class SubscribeToFeed
{
    public function __construct(private FeedDiscovery $discovery, private FeedImporter $importer) {}

    /**
     * @throws ValidationException when no feed can be found
     */
    public function handle(User $user, string $input): RedirectResponse
    {
        try {
            ['url' => $url, 'feed' => $parsed] = $this->discovery->discover($input);
        } catch (FeedNotFoundException $exception) {
            throw ValidationException::withMessages(['url' => $exception->getMessage()]);
        }

        $feed = $user->feeds()->firstWhere('url', $url);

        if ($feed !== null) {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'You already follow '.$feed->title.'.']);

            return to_route('feeds.show', $feed);
        }

        $feed = $user->feeds()->create([
            'title' => Str::limit($parsed->title, 250),
            'url' => $url,
            'site_url' => $parsed->siteUrl,
            'is_youtube' => str_starts_with($url, 'https://www.youtube.com/feeds/'),
        ]);

        $this->importer->import($feed, $parsed);
        $count = $feed->libraryItems()->count();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Subscribed to '.$feed->title.' ('.$count.' items).']);

        return to_route('feeds.show', $feed);
    }
}

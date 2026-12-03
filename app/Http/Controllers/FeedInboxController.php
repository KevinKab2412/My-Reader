<?php

namespace App\Http\Controllers;

use App\Enums\ItemLocation;
use App\Http\Resources\ItemSummaryResource;
use App\Jobs\RefreshFeed;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FeedInboxController extends Controller
{
    /** Feeds older than this are refreshed in the background when the Feed inbox is opened. */
    private const STALE_AFTER_MINUTES = 30;

    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        $user->feeds()
            ->where(fn ($query) => $query->whereNull('last_fetched_at')
                ->orWhere('last_fetched_at', '<', now()->subMinutes(self::STALE_AFTER_MINUTES)))
            ->each(fn ($feed) => RefreshFeed::dispatch($feed));

        $items = $user->items()
            ->where('location', ItemLocation::Feed)
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->simplePaginate(40);

        return Inertia::render('feed/Index', [
            'items' => ItemSummaryResource::collection($items),
            'hasFeeds' => $user->feeds()->exists(),
        ]);
    }
}

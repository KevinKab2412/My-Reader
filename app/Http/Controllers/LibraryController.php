<?php

namespace App\Http\Controllers;

use App\Enums\ItemKind;
use App\Enums\ItemLocation;
use App\Http\Resources\ItemSummaryResource;
use App\Jobs\RefreshFeed;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One stream of everything saved and every followed feed's posts, newest arrivals first, plus the archive.
 */
class LibraryController extends Controller
{
    /** Feeds older than this are refreshed in the background when the library is opened. */
    private const STALE_AFTER_MINUTES = 30;

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $location = ItemLocation::tryFrom($request->string('location')->toString()) ?? ItemLocation::Library;
        $kind = ItemKind::tryFrom($request->string('kind')->toString());

        $user->feeds()
            ->where(fn ($query) => $query->whereNull('last_fetched_at')
                ->orWhere('last_fetched_at', '<', now()->subMinutes(self::STALE_AFTER_MINUTES)))
            ->each(fn ($feed) => RefreshFeed::dispatch($feed));

        $scoped = $user->items()->when($kind, fn ($query) => $query->where('kind', $kind));

        $items = (clone $scoped)
            ->where('location', $location)
            ->orderByDesc('location_changed_at')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->simplePaginate(30)
            ->withQueryString();

        $counts = (clone $scoped)
            ->selectRaw('location, count(*) as total')
            ->groupBy('location')
            ->pluck('total', 'location');

        return Inertia::render('library/Index', [
            'items' => ItemSummaryResource::collection($items),
            'location' => $location,
            'kind' => $kind,
            'counts' => $counts,
        ]);
    }
}

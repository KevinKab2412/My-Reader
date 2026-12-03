<?php

namespace App\Http\Controllers;

use App\Enums\ItemLocation;
use App\Http\Requests\StoreFeedRequest;
use App\Http\Resources\FeedResource;
use App\Http\Resources\ItemSummaryResource;
use App\Jobs\RefreshFeed;
use App\Models\Feed;
use App\Services\Feeds\FeedDiscovery;
use App\Services\Feeds\FeedImporter;
use App\Services\Feeds\FeedNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FeedController extends Controller
{
    public function index(Request $request): Response
    {
        $feeds = $request->user()->feeds()->withCount('unprocessedItems')->orderBy('title')->get();

        return Inertia::render('feeds/Index', [
            'feeds' => FeedResource::collection($feeds),
        ]);
    }

    public function store(StoreFeedRequest $request, FeedDiscovery $discovery, FeedImporter $importer): RedirectResponse
    {
        try {
            ['url' => $url, 'feed' => $parsed] = $discovery->discover($request->validated('url'));
        } catch (FeedNotFoundException $exception) {
            throw ValidationException::withMessages(['url' => $exception->getMessage()]);
        }

        $feed = $request->user()->feeds()->firstWhere('url', $url);

        if ($feed !== null) {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'You already follow '.$feed->title.'.']);

            return to_route('feeds.show', $feed);
        }

        $feed = $request->user()->feeds()->create([
            'title' => Str::limit($parsed->title, 250),
            'url' => $url,
            'site_url' => $parsed->siteUrl,
            'is_youtube' => str_starts_with($url, 'https://www.youtube.com/feeds/'),
        ]);

        $count = $importer->import($feed, $parsed);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Subscribed to '.$feed->title.' ('.$count.' items).']);

        return to_route('feeds.show', $feed);
    }

    public function show(Feed $feed): Response
    {
        Gate::authorize('view', $feed);

        $items = $feed->items()
            ->where('location', ItemLocation::Feed)
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->simplePaginate(50);

        return Inertia::render('feeds/Show', [
            'feed' => FeedResource::make($feed->loadCount('unprocessedItems')),
            'items' => ItemSummaryResource::collection($items),
        ]);
    }

    public function refresh(Feed $feed): RedirectResponse
    {
        Gate::authorize('update', $feed);

        RefreshFeed::dispatchSync($feed);

        $feed->refresh();

        Inertia::flash('toast', $feed->last_error !== null
            ? ['type' => 'error', 'message' => 'Refresh failed: '.$feed->last_error]
            : ['type' => 'success', 'message' => 'Feed refreshed.']);

        return back();
    }

    public function destroy(Feed $feed): RedirectResponse
    {
        Gate::authorize('delete', $feed);

        $feed->unprocessedItems()->delete();
        $feed->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Unsubscribed from '.$feed->title.'.']);

        return to_route('feeds.index');
    }
}

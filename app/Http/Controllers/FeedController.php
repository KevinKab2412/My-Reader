<?php

namespace App\Http\Controllers;

use App\Actions\SubscribeToFeed;
use App\Enums\ItemLocation;
use App\Http\Requests\StoreFeedRequest;
use App\Http\Resources\FeedResource;
use App\Http\Resources\ItemSummaryResource;
use App\Jobs\RefreshFeed;
use App\Models\Feed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class FeedController extends Controller
{
    public function index(Request $request): Response
    {
        $feeds = $request->user()->feeds()->withCount('libraryItems')->orderBy('title')->get();

        return Inertia::render('feeds/Index', [
            'feeds' => FeedResource::collection($feeds),
        ]);
    }

    public function store(StoreFeedRequest $request, SubscribeToFeed $subscribe): RedirectResponse
    {
        return $subscribe->handle($request->user(), $request->validated('url'));
    }

    public function show(Feed $feed): Response
    {
        Gate::authorize('view', $feed);

        $items = $feed->items()
            ->where('location', ItemLocation::Library)
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->simplePaginate(50);

        return Inertia::render('feeds/Show', [
            'feed' => FeedResource::make($feed->loadCount('libraryItems')),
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

    /**
     * Unsubscribe and delete every post the feed brought in, archived ones included, with their highlights.
     * They are removed for good so that subscribing again brings them back instead of skipping them as deleted.
     */
    public function destroy(Feed $feed): RedirectResponse
    {
        Gate::authorize('delete', $feed);

        $deleted = DB::transaction(function () use ($feed): int {
            $count = $feed->items()->withTrashed()->forceDelete();
            $feed->delete();

            return $count;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Unsubscribed from '.$feed->title.' and deleted its '.$deleted.' '.Str::plural('post', $deleted).'.']);

        return to_route('feeds.index');
    }
}

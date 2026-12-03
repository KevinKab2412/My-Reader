<?php

namespace App\Http\Controllers;

use App\Enums\ItemKind;
use App\Enums\ItemLocation;
use App\Http\Resources\ItemSummaryResource;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LibraryController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $location = ItemLocation::tryFrom($request->string('location')->toString());
        $location = in_array($location, ItemLocation::library(), true) ? $location : ItemLocation::Inbox;
        $kind = ItemKind::tryFrom($request->string('kind')->toString());

        $scoped = $request->user()->items()->when($kind, fn ($query) => $query->where('kind', $kind));

        $items = (clone $scoped)
            ->where('location', $location)
            ->orderByDesc('location_changed_at')
            ->orderByDesc('id')
            ->simplePaginate(30)
            ->withQueryString();

        $counts = (clone $scoped)
            ->whereIn('location', ItemLocation::library())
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

<?php

namespace App\Http\Controllers;

use App\Enums\ItemLocation;
use App\Http\Resources\ItemSummaryResource;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $items = $request->user()->items()
            ->whereIn('location', [ItemLocation::Inbox, ItemLocation::Later])
            ->orderByDesc('location_changed_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        return Inertia::render('Home', [
            'items' => ItemSummaryResource::collection($items),
            'bookmarklet' => route('save', ['token' => $request->user()->bookmarkletToken()]),
        ]);
    }
}

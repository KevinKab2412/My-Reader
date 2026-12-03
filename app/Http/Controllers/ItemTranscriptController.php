<?php

namespace App\Http\Controllers;

use App\Enums\ItemKind;
use App\Enums\TranscriptStatus;
use App\Http\Requests\UpdateTranscriptRequest;
use App\Models\Item;
use App\Services\YouTube\YouTubeClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ItemTranscriptController extends Controller
{
    public function update(UpdateTranscriptRequest $request, Item $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        if ($item->kind !== ItemKind::Video) {
            throw ValidationException::withMessages(['transcript' => 'Only videos have transcripts.']);
        }

        $item->update([
            'transcript' => YouTubeClient::paragraphsFromText($request->validated('transcript')),
            'transcript_status' => TranscriptStatus::Pasted,
        ]);

        return back();
    }
}

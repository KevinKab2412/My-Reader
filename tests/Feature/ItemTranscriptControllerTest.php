<?php

use App\Enums\FetchStatus;
use App\Enums\TranscriptStatus;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

it('stores a transcript copied from YouTube\'s transcript panel as timed paragraphs', function () {
    $item = Item::factory()->video()->create();

    $this->actingAs($item->user)
        ->put(route('items.transcript.update', $item), ['transcript' => "0:00\nToday we shape a boule.\n0:03\nFlour the bench lightly."])
        ->assertRedirect();

    expect($item->fresh())
        ->transcript_status->toBe(TranscriptStatus::Pasted)
        ->transcript->toEqual([[
            'start' => 0,
            'text' => 'Today we shape a boule. Flour the bench lightly.',
            'lines' => [
                ['start' => 0, 'text' => 'Today we shape a boule.'],
                ['start' => 3, 'text' => 'Flour the bench lightly.'],
            ],
        ]]);
});

it('rejects a transcript for an article', function () {
    $item = Item::factory()->create();

    $this->actingAs($item->user)
        ->put(route('items.transcript.update', $item), ['transcript' => 'Hello'])
        ->assertSessionHasErrors(['transcript' => 'Only videos have transcripts.']);
});

it('returns 404 for another user\'s video', function () {
    $item = Item::factory()->video()->create();

    $this->actingAs(User::factory()->create())
        ->put(route('items.transcript.update', $item), ['transcript' => 'Hello'])
        ->assertNotFound();
});

it('tries fetching a missing transcript again', function () {
    Queue::fake([FetchItemContent::class]);
    $item = Item::factory()->video()->create(['transcript_status' => TranscriptStatus::Unavailable]);

    $this->actingAs($item->user)->post(route('items.transcript.fetch', $item))->assertRedirect();

    expect($item->fresh())->transcript_status->toBeNull()->fetch_status->toBe(FetchStatus::Pending);
    Queue::assertPushed(FetchItemContent::class, fn (FetchItemContent $job) => $job->item->is($item));
});

it('leaves a pasted transcript alone when asked to fetch again', function () {
    Queue::fake([FetchItemContent::class]);
    $item = Item::factory()->video()->create(['transcript_status' => TranscriptStatus::Pasted]);

    $this->actingAs($item->user)->post(route('items.transcript.fetch', $item))->assertRedirect();

    expect($item->fresh()->transcript_status)->toBe(TranscriptStatus::Pasted);
    Queue::assertNothingPushed();
});

it('returns 404 when fetching the transcript of another user\'s video', function () {
    $item = Item::factory()->video()->create(['transcript_status' => TranscriptStatus::Unavailable]);

    $this->actingAs(User::factory()->create())->post(route('items.transcript.fetch', $item))->assertNotFound();
});

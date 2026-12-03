<?php

use App\Models\Highlight;
use App\Models\Item;
use App\Models\User;

describe('store', function () {
    it('saves the quote with its surrounding text exactly as selected', function () {
        $item = Item::factory()->create();

        $this->actingAs($item->user)
            ->post(route('highlights.store', $item), [
                'quote' => 'the main ingredient',
                'prefix' => 'Patience is ',
                'suffix' => ', and it is free. ',
                'position' => 12,
            ])
            ->assertRedirect();

        expect($item->highlights()->sole())
            ->quote->toBe('the main ingredient')
            ->prefix->toBe('Patience is ')
            ->suffix->toBe(', and it is free. ')
            ->position->toBe(12)
            ->note->toBeNull();
    });

    it('saves a highlight at the very start of the text with no prefix', function () {
        $item = Item::factory()->create();

        $this->actingAs($item->user)->post(route('highlights.store', $item), [
            'quote' => 'Patience', 'prefix' => '', 'suffix' => ' is', 'position' => 0, 'note' => 'Key idea',
        ]);

        expect($item->highlights()->sole())->prefix->toBe('')->note->toBe('Key idea');
    });

    it('requires a quote and a position', function () {
        $item = Item::factory()->create();

        $this->actingAs($item->user)
            ->post(route('highlights.store', $item), [])
            ->assertSessionHasErrors(['quote', 'position']);

        expect($item->highlights()->count())->toBe(0);
    });

    it('returns 404 when highlighting another user\'s item', function () {
        $item = Item::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post(route('highlights.store', $item), ['quote' => 'x', 'position' => 0])
            ->assertNotFound();

        expect($item->highlights()->count())->toBe(0);
    });
});

describe('update', function () {
    it('adds a note to a highlight', function () {
        $highlight = Highlight::factory()->create();

        $this->actingAs($highlight->item->user)
            ->patch(route('highlights.update', $highlight), ['note' => 'Try this on Sunday.'])
            ->assertRedirect();

        expect($highlight->fresh()->note)->toBe('Try this on Sunday.');
    });

    it('clears a note', function () {
        $highlight = Highlight::factory()->create(['note' => 'Old']);

        $this->actingAs($highlight->item->user)->patch(route('highlights.update', $highlight), ['note' => null]);

        expect($highlight->fresh()->note)->toBeNull();
    });

    it('returns 404 when editing another user\'s highlight', function () {
        $highlight = Highlight::factory()->create();

        $this->actingAs(User::factory()->create())
            ->patch(route('highlights.update', $highlight), ['note' => 'Mine now'])
            ->assertNotFound();

        expect($highlight->fresh()->note)->toBeNull();
    });
});

describe('destroy', function () {
    it('removes a highlight', function () {
        $highlight = Highlight::factory()->create();

        $this->actingAs($highlight->item->user)->delete(route('highlights.destroy', $highlight))->assertRedirect();

        $this->assertModelMissing($highlight);
    });

    it('returns 404 when removing another user\'s highlight', function () {
        $highlight = Highlight::factory()->create();

        $this->actingAs(User::factory()->create())->delete(route('highlights.destroy', $highlight))->assertNotFound();

        $this->assertModelExists($highlight);
    });
});

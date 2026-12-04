<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('notes')->where('type', 'note')->update(['type' => 'atomic']);

        DB::table('note_references')
            ->leftJoin('items', 'items.id', '=', 'note_references.item_id')
            ->leftJoin('highlights', 'highlights.id', '=', 'note_references.highlight_id')
            ->select('note_references.id', 'items.url', 'items.title', 'highlights.position')
            ->chunkById(250, function (Collection $references): void {
                foreach ($references as $reference) {
                    DB::table('note_references')->where('id', $reference->id)->update([
                        'position' => $reference->position,
                        'source_url' => $reference->url,
                        'source_title' => $reference->title,
                    ]);
                }
            }, 'note_references.id', 'id');
    }

    public function down(): void
    {
        DB::table('notes')->where('type', 'atomic')->update(['type' => 'note']);
    }
};

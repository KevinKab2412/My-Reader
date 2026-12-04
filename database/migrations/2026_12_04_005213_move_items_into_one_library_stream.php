<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Fold the Inbox, Later and Feed inbox locations into one library stream.
     */
    public function up(): void
    {
        DB::table('items')->whereIn('location', ['inbox', 'later', 'feed'])->update(['location' => 'library']);
    }

    /**
     * Reverse the migrations. Items return to the Inbox, since their earlier locations are not kept.
     */
    public function down(): void
    {
        DB::table('items')->where('location', 'library')->update(['location' => 'inbox']);
    }
};

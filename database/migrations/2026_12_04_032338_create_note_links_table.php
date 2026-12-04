<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('note_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_note_id')->constrained('notes')->cascadeOnDelete();
            $table->foreignId('to_note_id')->constrained('notes')->cascadeOnDelete();
            $table->string('relation');
            $table->text('reason')->nullable();
            $table->timestamps();

            $table->unique(['from_note_id', 'to_note_id', 'relation']);
            $table->index(['to_note_id', 'relation']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('note_links');
    }
};

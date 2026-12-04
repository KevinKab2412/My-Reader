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
        Schema::table('notes', function (Blueprint $table) {
            $table->boolean('nudges_enabled')->default(false)->after('filed_at');
        });

        Schema::create('note_threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('note_id')->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->text('quote');
            $table->text('prefix')->nullable();
            $table->text('suffix')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('note_thread_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('note_thread_id')->constrained()->cascadeOnDelete();
            $table->string('role');
            $table->text('content');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('note_thread_messages');
        Schema::dropIfExists('note_threads');

        Schema::table('notes', function (Blueprint $table) {
            $table->dropColumn('nudges_enabled');
        });
    }
};

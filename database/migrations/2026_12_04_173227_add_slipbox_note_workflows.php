<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table): void {
            $table->json('source_overview')->nullable();
        });

        Schema::table('notes', function (Blueprint $table): void {
            $table->foreignId('origin_note_id')->nullable()->constrained('notes')->nullOnDelete();
            $table->timestamp('later_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable();
            $table->string('project_state')->nullable();
        });

        Schema::table('note_references', function (Blueprint $table): void {
            $table->unsignedInteger('position')->nullable();
            $table->string('source_url', 2048)->nullable();
            $table->string('source_title')->nullable();
            $table->text('point')->nullable();
            $table->text('context')->nullable();
            $table->text('response')->nullable();
            $table->unique(['note_id', 'highlight_id']);
        });

        Schema::create('project_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained('notes')->cascadeOnDelete();
            $table->foreignId('capture_id')->nullable()->unique()->constrained('notes')->nullOnDelete();
            $table->text('body');
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('position');
            $table->timestamps();

            $table->index(['project_id', 'position']);
        });

        Schema::create('project_materials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained('notes')->cascadeOnDelete();
            $table->foreignId('note_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'note_id']);
            $table->unique(['project_id', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_materials');
        Schema::dropIfExists('project_actions');

        Schema::table('note_references', function (Blueprint $table): void {
            $table->dropUnique(['note_id', 'highlight_id']);
            $table->dropColumn(['position', 'source_url', 'source_title', 'point', 'context', 'response']);
        });

        Schema::table('notes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('origin_note_id');
            $table->dropColumn(['later_at', 'reviewed_at', 'start_date', 'due_date', 'project_state']);
        });

        Schema::table('items', function (Blueprint $table): void {
            $table->dropColumn('source_overview');
        });
    }
};

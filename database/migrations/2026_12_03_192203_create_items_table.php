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
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('feed_id')->nullable()->constrained()->nullOnDelete();
            $table->string('guid', 2048)->nullable();
            $table->string('url', 2048);
            $table->string('kind');
            $table->string('location');
            $table->string('fetch_status');
            $table->string('fetch_error')->nullable();
            $table->string('title')->nullable();
            $table->text('excerpt')->nullable();
            $table->string('author')->nullable();
            $table->string('site_name')->nullable();
            $table->string('thumbnail_url', 2048)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->longText('content_html')->nullable();
            $table->boolean('has_full_content')->default(false);
            $table->unsignedInteger('word_count')->nullable();
            $table->string('video_id')->nullable();
            $table->json('transcript')->nullable();
            $table->string('transcript_status')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('location_changed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'location', 'kind']);
            $table->index(['feed_id', 'location']);
            $table->index(['user_id', 'url']);
            $table->index(['feed_id', 'guid']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};

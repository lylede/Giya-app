<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Visit quests (panel revision, Ferolino, Montecillo and Barral).
 *
 * church_highlights: what a pilgrim can look for at a church, such as an
 * old image, a relic, a painted ceiling or a bell, with its story and where
 * to find it. Shown on the church page as "What to see", and used by the
 * "Find the highlight" quest.
 *
 * quest_completions: the small activities a pilgrim does at a stop of a
 * pilgrimage before marking it visited (pray, light a candle, find the
 * highlight, take a photo). One row per pilgrim, stop and quest.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('church_highlights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('church_id')->constrained('churches')->cascadeOnDelete();
            $table->string('title', 120);
            $table->text('description')->nullable();
            $table->string('where_to_look', 255)->nullable();
            $table->string('image_url', 500)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['church_id', 'sort_order']);
        });

        Schema::create('quest_completions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('devotees')->cascadeOnDelete();
            $table->foreignId('itinerary_stop_id')->constrained('itinerary_stops')->cascadeOnDelete();
            $table->foreignId('church_id')->constrained('churches')->cascadeOnDelete();
            $table->string('quest', 20);
            $table->foreignId('highlight_id')->nullable()->constrained('church_highlights')->nullOnDelete();
            $table->string('photo_url', 500)->nullable();
            $table->string('note', 200)->nullable();
            $table->timestamp('completed_at')->useCurrent();
            $table->unique(['user_id', 'itinerary_stop_id', 'quest']);
            $table->index(['user_id', 'quest']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quest_completions');
        Schema::dropIfExists('church_highlights');
    }
};

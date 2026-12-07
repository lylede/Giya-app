<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * card_stamps   every stamp on the 7-stamp card and where it came from:
 *               trip (2 for a finished trip of 3+ churches with its quests,
 *               a Visita Iglesia included; one pair a week), event (1 per
 *               passport event finished), mass (1 per weekend, a check-in
 *               during Mass with a photo; admins can remove a fake one)
 * trip_stories  a pilgrim's story of a finished trip, public once approved
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('card_stamps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('devotees')->cascadeOnDelete();
            $table->string('source', 10);                       // trip, event, mass
            $table->unsignedBigInteger('source_id');            // itinerary, event, or the Mass visit
            $table->unsignedTinyInteger('seq')->default(1);     // a trip's two stamps are 1 and 2
            $table->string('period', 10);                       // the week (Monday) or weekend (Saturday) it belongs to
            $table->foreignId('church_id')->nullable()->constrained('churches')->nullOnDelete();
            $table->string('photo_url', 500)->nullable();
            $table->timestamp('earned_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoked_reason', 200)->nullable();
            $table->unique(['user_id', 'source', 'source_id', 'seq']);
            $table->index(['user_id', 'source', 'period']);
        });

        Schema::create('trip_stories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('devotees')->cascadeOnDelete();
            $table->foreignId('itinerary_id')->constrained('itineraries')->cascadeOnDelete();
            $table->string('title', 120);
            $table->text('body');
            $table->string('status', 20)->default('Pending');   // Pending, Approved, Rejected
            $table->timestamps();
            $table->unique(['user_id', 'itinerary_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_stories');
        Schema::dropIfExists('card_stamps');
    }
};

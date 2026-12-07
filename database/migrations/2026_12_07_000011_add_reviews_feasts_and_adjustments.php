<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gamification polish.
 *
 * - An event with photo tasks waits for an administrator before it gives its
 *   stamps: a finished event is Pending, then Approved or Rejected (with a
 *   note the pilgrim sees). Events finished before this stay Approved.
 * - An event can be a municipal feast day, with its town.
 * - An administrator can give stamps by hand (source "admin") and every
 *   stamp can carry a note and who changed it, for the stamp history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('passport_event_completions', function (Blueprint $table) {
            $table->string('status', 10)->default('Approved')->after('event_id');   // Pending, Approved, Rejected
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->string('review_note', 300)->nullable();
            $table->index('status');
        });

        Schema::table('passport_events', function (Blueprint $table) {
            $table->string('kind', 10)->default('event')->after('title');           // event, feast
            $table->string('municipality', 120)->nullable()->after('church_id');
        });

        Schema::table('card_stamps', function (Blueprint $table) {
            $table->string('note', 300)->nullable();
            $table->unsignedBigInteger('changed_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('card_stamps', function (Blueprint $table) {
            $table->dropColumn(['note', 'changed_by']);
        });
        Schema::table('passport_events', function (Blueprint $table) {
            $table->dropColumn(['kind', 'municipality']);
        });
        Schema::table('passport_event_completions', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'reviewed_at', 'reviewed_by', 'review_note']);
        });
    }
};

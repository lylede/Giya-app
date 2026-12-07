<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * More for the Pilgrim Passport, set by admins:
 *
 * passport_quests       quests on every church's page at once
 * passport_events       time-limited events: a photo scavenger hunt, a
 *                       selfie with the priest; at one church or any
 * passport_event_tasks  the steps of an event
 * passport_event_completions  a pilgrim who finished an event
 *
 * And seen_at on church stamps, so the "You earned this stamp" window
 * shows once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('passport_quests', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->text('description')->nullable();
            $table->boolean('needs_photo')->default(false);
            $table->boolean('is_required')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('passport_events', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->text('description')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            // One church, or null for any church.
            $table->foreignId('church_id')->nullable()->constrained('churches')->nullOnDelete();
            // itinerary, discount, premium_week, premium_month, or null for the stamp alone
            $table->string('reward_type', 20)->nullable();
            $table->unsignedInteger('reward_value')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('passport_event_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained('passport_events')->cascadeOnDelete();
            $table->string('title', 120);
            $table->text('description')->nullable();
            $table->boolean('needs_photo')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
        });

        Schema::create('passport_event_completions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('devotees')->cascadeOnDelete();
            $table->foreignId('event_id')->constrained('passport_events')->cascadeOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->unique(['user_id', 'event_id']);
        });

        Schema::table('church_stamps', function (Blueprint $table) {
            $table->timestamp('seen_at')->nullable();
        });

        // An event's reward is kept with the stamp card rewards.
        Schema::table('stamp_rewards', function (Blueprint $table) {
            $table->unsignedBigInteger('event_id')->nullable();
            $table->unsignedInteger('card_number')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('stamp_rewards', function (Blueprint $table) {
            $table->dropColumn('event_id');
        });
        Schema::table('church_stamps', function (Blueprint $table) {
            $table->dropColumn('seen_at');
        });
        Schema::dropIfExists('passport_event_completions');
        Schema::dropIfExists('passport_event_tasks');
        Schema::dropIfExists('passport_events');
        Schema::dropIfExists('passport_quests');
    }
};

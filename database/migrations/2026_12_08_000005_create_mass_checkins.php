<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mass check-in in two steps: check in around the start (with a photo),
 * then collect the stamp at the church once Mass has ended.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mass_checkins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('devotees')->cascadeOnDelete();
            $table->foreignId('church_id')->constrained('churches')->cascadeOnDelete();
            $table->unsignedBigInteger('schedule_id')->nullable();
            $table->unsignedBigInteger('visit_history_id')->nullable();
            $table->string('photo_url', 500);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamp('checked_in_at');
            $table->timestamp('reminded_at')->nullable();   // "Mass has ended: collect your stamp"
            $table->timestamp('collected_at')->nullable();
            $table->unsignedBigInteger('card_stamp_id')->nullable();
            $table->index(['user_id', 'checked_in_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mass_checkins');
    }
};

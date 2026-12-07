<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* "Remind me" on a Mass in a church's schedule: a note an hour before it
   starts, every week for a weekly Mass (MassReminders). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mass_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('devotees')->cascadeOnDelete();
            $table->foreignId('schedule_id')->constrained('schedules')->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday')->nullable();   // 0 = Sunday; null for a dated Mass
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'schedule_id', 'weekday']);
        });

        // Which Mass a Mass stamp was for, and whether an admin has looked at its photo.
        Schema::table('card_stamps', function (Blueprint $table) {
            $table->foreignId('schedule_id')->nullable()->constrained('schedules')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('card_stamps', function (Blueprint $table) {
            $table->dropConstrainedForeignId('schedule_id');
            $table->dropColumn('reviewed_at');
        });
        Schema::dropIfExists('mass_reminders');
    }
};

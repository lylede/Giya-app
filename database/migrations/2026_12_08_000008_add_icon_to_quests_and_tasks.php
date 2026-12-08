<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The drawn icon an administrator picks for a quest or an event task.
 * Empty means the default: a camera for a photo, otherwise a pennant
 * (quests) or a star (event tasks).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['passport_quests', 'church_badges', 'passport_event_tasks'] as $t) {
            if (Schema::hasTable($t) && ! Schema::hasColumn($t, 'icon')) {
                Schema::table($t, fn (Blueprint $table) => $table->string('icon', 20)->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (['passport_quests', 'church_badges', 'passport_event_tasks'] as $t) {
            if (Schema::hasColumn($t, 'icon')) {
                Schema::table($t, fn (Blueprint $table) => $table->dropColumn('icon'));
            }
        }
    }
};

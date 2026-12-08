<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Removing an event keeps it, for the record: its tasks, pilgrims, photos
 * and stamps stay, under Removed in Faith Quests > Events, and it can be
 * restored. Who removed it, and when.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('passport_events', function (Blueprint $table) {
            $table->softDeletes();
            $table->unsignedBigInteger('deleted_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('passport_events', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn('deleted_by');
        });
    }
};

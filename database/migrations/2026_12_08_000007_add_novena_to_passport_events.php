<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A novena of Masses, like Simbang Gabi: kind "novena", finished by hearing
 * Mass on so many nights (one Mass check-in a night) within the event's
 * dates, every night in a row unless the administrator allows gaps.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('passport_events', function (Blueprint $table) {
            $table->unsignedSmallInteger('nights')->nullable();
            $table->boolean('every_night')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('passport_events', function (Blueprint $table) {
            $table->dropColumn(['nights', 'every_night']);
        });
    }
};

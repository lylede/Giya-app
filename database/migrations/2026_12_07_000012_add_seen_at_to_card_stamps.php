<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The "You earned a stamp!" window shows card stamps (a finished trip's two,
 * stamps given by hand) once. Church stamps no longer show it: stamps come
 * from whole trips, not single churches. Stamps from before count as seen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('card_stamps', function (Blueprint $table) {
            $table->timestamp('seen_at')->nullable();
        });

        DB::table('card_stamps')->update(['seen_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('card_stamps', function (Blueprint $table) {
            $table->dropColumn('seen_at');
        });
    }
};

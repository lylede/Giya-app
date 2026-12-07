<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Churches are not a service, so pilgrims no longer give them stars. What
 * they write about a church stays, as a comment. Stars given with no words
 * say nothing once the stars are gone, so those rows go too.
 *
 * The app's own feedback (app_feedback) keeps its stars: that one rates GIYA.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('feedback', 'rating')) {
            return;
        }

        DB::table('feedback')
            ->where(fn ($q) => $q->whereNull('comment')->orWhereRaw("TRIM(comment) = ''"))
            ->delete();

        Schema::table('feedback', function (Blueprint $table) {
            $table->dropColumn('rating');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('feedback', 'rating')) {
            return;
        }

        Schema::table('feedback', function (Blueprint $table) {
            $table->unsignedTinyInteger('rating')->nullable()->after('visit_history_id');
        });
    }
};

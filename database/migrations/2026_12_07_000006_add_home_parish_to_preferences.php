<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* My Parish: the church a pilgrim goes to for Sunday Mass. Its next Mass is
   on Profile, and the Saturday evening reminder names it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devotee_preferences', function (Blueprint $table) {
            $table->foreignId('home_church_id')->nullable()->constrained('churches')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('devotee_preferences', function (Blueprint $table) {
            $table->dropConstrainedForeignId('home_church_id');
        });
    }
};

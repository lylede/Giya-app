<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* How many stamps on the 7-stamp card an event gives, set by the admin. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('passport_events', function (Blueprint $table) {
            $table->unsignedTinyInteger('stamps')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('passport_events', function (Blueprint $table) {
            $table->dropColumn('stamps');
        });
    }
};

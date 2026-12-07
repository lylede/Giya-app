<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two more stamp card rewards: a Pilgrim Certificate and a gold profile
 * frame with a title ("Faithful Pilgrim"). The title is kept with the reward
 * so changing it later does not rename what pilgrims already earned.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stamp_rewards', function (Blueprint $table) {
            $table->string('title', 80)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stamp_rewards', function (Blueprint $table) {
            $table->dropColumn('title');
        });
    }
};

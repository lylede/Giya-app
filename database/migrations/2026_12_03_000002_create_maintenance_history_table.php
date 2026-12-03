<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each time maintenance mode is turned on: when, by whom, the message pilgrims saw, and when it ended. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_history', function (Blueprint $table) {
            $table->id();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('started_by', 150)->nullable();
            $table->string('ended_by', 150)->nullable();
            $table->string('message', 300)->nullable();
            $table->timestamp('back_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_history');
    }
};

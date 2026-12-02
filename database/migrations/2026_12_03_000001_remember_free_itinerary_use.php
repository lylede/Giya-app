<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deleting an account and signing up again must not hand back the free
 * itineraries. When a devotee deletes their own account we keep only a keyed
 * hash of the email (never the email) and how many itineraries they had used.
 * A new account with the same email starts with that many already used,
 * copied into devotees.itineraries_carried so changing the email later does
 * not undo it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deleted_account_usage', function (Blueprint $table) {
            $table->id();
            $table->string('email_hash', 64)->unique();
            $table->unsignedInteger('itineraries_used')->default(0);
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::table('devotees', function (Blueprint $table) {
            $table->unsignedInteger('itineraries_carried')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('devotees', function (Blueprint $table) {
            $table->dropColumn('itineraries_carried');
        });
        Schema::dropIfExists('deleted_account_usage');
    }
};

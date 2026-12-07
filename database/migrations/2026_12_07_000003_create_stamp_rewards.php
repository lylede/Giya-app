<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The pilgrim stamp card: one stamp for every week with a church visit,
 * seven to a card. A full card earns the reward the admin chose at that
 * moment, kept here so changing the reward later does not change what an
 * earlier card already gave.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stamp_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('devotees')->cascadeOnDelete();
            $table->unsignedInteger('card_number');
            // itinerary, discount, premium_week or premium_month
            $table->string('type', 20);
            // extra itineraries, or percent off; days for Premium
            $table->unsignedInteger('value')->default(1);
            $table->timestamp('granted_at')->nullable();
            // Premium: the window it covers.
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            // Discount: the payment it went to, and when that payment went through.
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->timestamp('used_at')->nullable();

            $table->unique(['user_id', 'card_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stamp_rewards');
    }
};

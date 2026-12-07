<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The sacraments and services a parish offers (baptism, confirmation,
 * weddings, funerals and more) with their fees, schedule and requirements,
 * shown on the church page's Services tab and kept by the admin
 * (Destinations > a church > Services).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('church_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('church_id')->constrained('churches')->cascadeOnDelete();
            $table->string('kind', 30);                       // baptism, confirmation, wedding, funeral, ...
            $table->string('name', 120)->nullable();           // the parish's own name for it, or an "other" service
            $table->decimal('price_min', 10, 2)->nullable();   // empty: ask the parish office
            $table->decimal('price_max', 10, 2)->nullable();   // a range, when it varies
            $table->string('price_note', 120)->nullable();     // "per child", "love offering"
            $table->string('schedule', 160)->nullable();       // "Sundays, 11:00 AM"
            $table->text('requirements')->nullable();          // one per line
            $table->string('how_to', 300)->nullable();         // how to book
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['church_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('church_services');
    }
};

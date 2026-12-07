<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The Pilgrim Passport as a book of church pages, like visa pages.
 *
 * church_badges     the badges an admin adds to one church ("Photo with the
 *                   Santo Niño"), on top of the standard ones every church has
 * passport_badges   the badges a pilgrim has collected at a church
 * church_stamps     the church's official stamp, given once every required
 *                   badge there is collected
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('church_badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('church_id')->constrained('churches')->cascadeOnDelete();
            $table->string('title', 120);
            $table->text('description')->nullable();
            $table->boolean('needs_photo')->default(true);
            $table->boolean('is_required')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('passport_badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('devotees')->cascadeOnDelete();
            $table->foreignId('church_id')->constrained('churches')->cascadeOnDelete();
            // pray, candle, highlight, photo, or b<church_badges id>
            $table->string('badge', 40);
            $table->string('photo_url', 500)->nullable();
            $table->string('note', 200)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unique(['user_id', 'church_id', 'badge']);
        });

        Schema::create('church_stamps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('devotees')->cascadeOnDelete();
            $table->foreignId('church_id')->constrained('churches')->cascadeOnDelete();
            $table->timestamp('stamped_at')->nullable();
            $table->unique(['user_id', 'church_id']);
        });

        // Quests already done on trips count as badges at that church.
        if (Schema::hasTable('quest_completions')) {
            DB::table('quest_completions')->orderBy('completed_at')->orderBy('id')
                ->chunk(500, function ($rows) {
                    $insert = [];
                    foreach ($rows as $r) {
                        $insert[] = [
                            'user_id'      => $r->user_id,
                            'church_id'    => $r->church_id,
                            'badge'        => $r->quest,
                            'photo_url'    => $r->photo_url,
                            'note'         => $r->note,
                            'completed_at' => $r->completed_at,
                        ];
                    }
                    DB::table('passport_badges')->insertOrIgnore($insert);
                });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('church_stamps');
        Schema::dropIfExists('passport_badges');
        Schema::dropIfExists('church_badges');
    }
};

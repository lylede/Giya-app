<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One church's changes to the visit quests (QuestSetup): a quest hidden
 * there, renamed, or counted differently for the trip's stamps. Quests only
 * that church has stay in church_badges.
 *
 * Magellan's Cross gets its own wording as a first example: a candle and a
 * photo at the Cross itself. An admin can change or reset it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('churches', function (Blueprint $table) {
            $table->json('quest_setup')->nullable();
        });

        DB::table('churches')->where('name', 'like', '%Magellan%')->whereNull('quest_setup')->update([
            'quest_setup' => json_encode([
                'candle' => [
                    'title' => 'Light a candle at the Cross',
                    'sub'   => 'Light a candle at the Cross and offer your intention, as pilgrims have done here for centuries.',
                ],
                'photo' => [
                    'title' => 'Take a photo at the site',
                    'sub'   => 'Take a photo of Magellan\'s Cross under the painted ceiling of its kiosk.',
                ],
            ]),
        ]);
    }

    public function down(): void
    {
        Schema::table('churches', function (Blueprint $table) {
            $table->dropColumn('quest_setup');
        });
    }
};

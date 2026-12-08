<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\ChurchCategory;
use App\Models\ChurchHighlight;
use App\Models\Itinerary;
use App\Models\ItineraryStop;
use App\Models\ItineraryType;
use App\Models\QuestCompletion;
use App\Models\User;
use App\Models\VisitHistory;
use App\Support\VisitQuests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Visit quests (panel revision): at a stop the pilgrim prays, lights a
 * candle, finds the highlight or takes a photo; one quest unlocks Mark
 * visited, which gives the passport stamp and any badge just earned.
 */
class VisitQuestsTest extends TestCase
{
    /** At the test churches (10.3, 123.9): visit quests need the phone there. */
    private const HERE = ['lat' => 10.3, 'lng' => 123.9];

    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->person('pilgrim@example.com');
    }

    private function person(string $email): User
    {
        return User::create([
            'name' => 'Juan dela Cruz', 'email' => $email, 'password_hash' => bcrypt('secret'),
            'role' => 'devotee', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return ItineraryStop[] */
    private function trip(string $type = 'Custom', int $stops = 2, string $category = 'Church'): array
    {
        $cat = ChurchCategory::firstOrCreate(['name' => $category], ['created_at' => now(), 'updated_at' => now()]);
        $t = ItineraryType::firstOrCreate(['name' => $type], ['is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $trip = Itinerary::create([
            'user_id' => $this->user->id, 'itinerary_type_id' => $t->id, 'name' => 'Holy Week',
            'status' => 'Upcoming', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $out = [];
        for ($i = 0; $i < $stops; $i++) {
            $church = Church::create([
                'name' => "Parish $i", 'category_id' => $cat->id, 'location' => 'Cebu', 'municipality' => 'Cebu City',
                'latitude' => 10.3, 'longitude' => 123.9, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $out[] = ItineraryStop::create(['itinerary_id' => $trip->id, 'church_id' => $church->id, 'stop_order' => $i + 1, 'is_visited' => false]);
        }

        return $out;
    }

    private function url(string $name, ItineraryStop $stop, array $more = []): string
    {
        return route($name, ['itinerary' => $stop->itinerary_id, 'stop' => $stop->id] + $more);
    }

    public function test_the_quests_screen_lists_the_quests_and_mark_waits_for_one(): void
    {
        [$stop] = $this->trip();

        $html = $this->actingAs($this->user)->get($this->url('plan.quests', $stop))->assertOk()
            ->assertSee(__('giya.quest.pray_plain'))
            ->assertSee(__('giya.quest.candle_t'))
            ->assertSee(__('giya.quest.photo_t'))
            ->assertDontSee(__('giya.quest.highlight_t'))   // this church has no highlight yet
            ->assertSee(__('giya.quest.need_one'))
            ->getContent();

        $this->assertMatchesRegularExpression('/<button type="submit" class="btn btn-primary vq-mark"\s+disabled/', $html);
    }

    public function test_marking_without_a_quest_is_refused_everywhere(): void
    {
        [$stop] = $this->trip();

        $this->actingAs($this->user)->postJson(route('plan.stop.visited'), ['stop_id' => $stop->id])
            ->assertStatus(422)->assertJsonPath('reason', 'quest_needed');

        $this->actingAs($this->user)->post($this->url('plan.quests.mark', $stop))
            ->assertRedirect($this->url('plan.quests', $stop))->assertSessionHas('error');

        $this->assertFalse($stop->fresh()->is_visited);
        $this->assertSame(0, VisitHistory::count());
    }

    public function test_one_quest_then_mark_gives_the_stamp_and_the_first_badge(): void
    {
        [$stop] = $this->trip();

        $this->actingAs($this->user)->post($this->url('plan.quests.complete', $stop, ['quest' => 'candle']), self::HERE + ['note' => 'For my lola'])
            ->assertRedirect($this->url('plan.quests', $stop));
        $this->assertSame('For my lola', QuestCompletion::sole()->note);

        $this->actingAs($this->user)->post($this->url('plan.quests.mark', $stop))
            ->assertRedirect($this->url('plan.quests.stamp', $stop))
            ->assertSessionHas('new_badges', ['first_visit']);

        $this->assertTrue($stop->fresh()->is_visited);
        $this->assertSame(1, VisitHistory::where('church_id', $stop->church_id)->count());
        $this->assertSame('Active', $stop->itinerary->fresh()->status);

        $this->actingAs($this->user)->withSession(['new_badges' => ['first_visit']])->get($this->url('plan.quests.stamp', $stop))->assertOk()
            ->assertSee(__('giya.stamp.title'))
            ->assertSee(__('giya.badge.first_visit_t'))
            ->assertSee(__('giya.stamp.next_stop', ['church' => 'Parish 1']));
    }

    public function test_a_visita_iglesia_shares_out_the_fourteen_stations(): void
    {
        $stops = $this->trip('Visita Iglesia', 7);
        $this->assertSame([5, 6], VisitQuests::stations($stops[2]));
        $this->assertSame([13, 14], VisitQuests::stations($stops[6]));

        $this->actingAs($this->user)->get($this->url('plan.quests.show', $stops[2], ['quest' => 'pray']))->assertOk()
            ->assertSee(__('giya.station.5'))
            ->assertSee(__('giya.station.6'))
            ->assertSee(__('giya.quest.response'));
    }

    public function test_a_fourteen_church_visita_prays_one_station_each(): void
    {
        $stops = $this->trip('Visita Iglesia', 14);
        $this->assertSame([3], VisitQuests::stations($stops[2]));
        $this->assertSame([], VisitQuests::stations($this->trip('Custom', 1)[0]));
    }

    public function test_the_highlight_quest_appears_once_the_church_has_one(): void
    {
        [$stop] = $this->trip();
        $h = ChurchHighlight::create(['church_id' => $stop->church_id, 'title' => 'The image of the Santo Niño', 'where_to_look' => 'Beside the main altar']);

        $this->actingAs($this->user)->get($this->url('plan.quests', $stop))->assertSee(__('giya.quest.highlight_t'));
        $this->actingAs($this->user)->get($this->url('plan.quests.show', $stop, ['quest' => 'highlight']))->assertOk()
            ->assertSee('The image of the Santo Niño')->assertSee('Beside the main altar');

        $this->actingAs($this->user)->post($this->url('plan.quests.complete', $stop, ['quest' => 'highlight']), self::HERE);
        $this->assertSame($h->id, QuestCompletion::sole()->highlight_id);
    }

    public function test_a_visit_photo_is_saved_and_shown_in_the_passport(): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD is needed for a fake photo.');
        }
        [$stop] = $this->trip();

        $this->actingAs($this->user)->post($this->url('plan.quests.complete', $stop, ['quest' => 'photo']), self::HERE + [
            'photo' => UploadedFile::fake()->image('visit.jpg', 400, 300),
        ])->assertRedirect($this->url('plan.quests', $stop));

        $photo = QuestCompletion::sole()->photo_url;
        $this->assertStringStartsWith('/images/visits/visit-'.$this->user->id.'-'.$stop->id, $photo);
        $this->assertFileExists(public_path(ltrim($photo, '/')));

        $this->actingAs($this->user)->get(route('profile', ['tab' => 'passport']))->assertSee($photo, false);

        @unlink(public_path(ltrim($photo, '/')));
    }

    public function test_a_big_camera_photo_is_made_small_before_it_is_stored(): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD is needed for a fake photo.');
        }
        [$stop] = $this->trip();

        $this->actingAs($this->user)->post($this->url('plan.quests.complete', $stop, ['quest' => 'photo']), self::HERE + [
            'photo' => UploadedFile::fake()->image('camera.png', 4000, 3000),
        ])->assertRedirect($this->url('plan.quests', $stop));

        $file = public_path(ltrim(QuestCompletion::sole()->photo_url, '/'));
        [$w, $h, $type] = getimagesize($file);
        $this->assertSame([1600, 1200, IMAGETYPE_JPEG], [$w, $h, $type]);
        @unlink($file);
    }

    public function test_storage_refusing_the_photo_shows_a_message_not_an_error_page(): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD is needed for a fake photo.');
        }
        config(['services.supabase.url' => 'https://abcdefgh.supabase.co', 'services.supabase.key' => 'test-key']);
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response('{"statusCode":"413","error":"Payload too large"}', 400)]);
        [$stop] = $this->trip();

        $this->actingAs($this->user)->from($this->url('plan.quests.show', $stop, ['quest' => 'photo']))
            ->post($this->url('plan.quests.complete', $stop, ['quest' => 'photo']), self::HERE + [
                'photo' => UploadedFile::fake()->image('camera.jpg', 800, 600),
            ])
            ->assertRedirect($this->url('plan.quests.show', $stop, ['quest' => 'photo']))
            ->assertSessionHasErrors(['photo' => __('giya.quest.photo_failed')]);

        $this->assertSame(0, QuestCompletion::count());
    }

    public function test_someone_else_cannot_open_or_tick_your_quests(): void
    {
        [$stop] = $this->trip();
        $other = $this->person('other@example.com');

        $this->actingAs($other)->get($this->url('plan.quests', $stop))->assertForbidden();
        $this->actingAs($other)->post($this->url('plan.quests.complete', $stop, ['quest' => 'candle']), self::HERE)->assertForbidden();
        $this->actingAs($other)->post($this->url('plan.quests.mark', $stop))->assertForbidden();
        $this->assertSame(0, QuestCompletion::count());
    }

    public function test_the_trip_screen_sends_mark_to_the_quests(): void
    {
        [$stop] = $this->trip();

        $this->actingAs($this->user)->get(route('plan.show', $stop->itinerary_id))->assertOk()
            ->assertSee(__('giya.quest.open_btn'))
            ->assertSee('id="arriveGo"', false)
            ->assertSee('stops\\/__STOP__\\/quests', false);
    }

    public function test_the_passport_counts_stamps_and_badges(): void
    {
        $stops = $this->trip('Custom', 2, 'Basilica');
        foreach ($stops as $stop) {
            $this->actingAs($this->user)->post($this->url('plan.quests.complete', $stop, ['quest' => 'pray']), self::HERE);
            $this->actingAs($this->user)->post($this->url('plan.quests.mark', $stop));
        }

        $this->actingAs($this->user)->get(route('profile', ['tab' => 'passport']))->assertOk()
            ->assertSee(__('giya.profile.my_stamps'))
            ->assertSee('Parish 0')->assertSee('Parish 1')
            ->assertSee(__('giya.badge.first_visit_t'))
            ->assertSee(__('giya.badge.first_basilica_b'))
            ->assertSee(__('giya.passport.progress', ['have' => 2, 'goal' => 10]));
    }

    public function test_quests_count_only_at_the_church_unless_an_admin_turns_it_off(): void
    {
        [$stop] = $this->trip();
        $far = ['lat' => 10.45, 'lng' => 123.75];   // about 20 km away

        // The page sends the phone's position with every quest.
        $this->actingAs($this->user)->get($this->url('plan.quests.show', $stop, ['quest' => 'candle']))->assertOk()
            ->assertSee('data-place="1"', false)->assertSee('giya-place.js', false);

        // Far away, or no position: refused.
        $this->actingAs($this->user)->post($this->url('plan.quests.complete', $stop, ['quest' => 'candle']), $far)
            ->assertSessionHasErrors(['place' => __('giya.quest.not_there', ['church' => $stop->church->name])]);
        $this->actingAs($this->user)->post($this->url('plan.quests.complete', $stop, ['quest' => 'pray']))
            ->assertSessionHasErrors('place');
        $this->assertSame(0, QuestCompletion::count());

        // A check-in there earlier today is not enough.
        \App\Models\VisitHistory::create(['user_id' => $this->user->id, 'church_id' => $stop->church_id, 'visited_at' => now(),
            'completion_status' => 'Completed', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->user)->post($this->url('plan.quests.complete', $stop, ['quest' => 'pray']), $far)
            ->assertSessionHasErrors('place');

        // A rough position (a laptop guessing from its connection) is not enough either.
        $this->actingAs($this->user)->post($this->url('plan.quests.complete', $stop, ['quest' => 'pray']), self::HERE + ['acc' => 4000])
            ->assertSessionHasErrors(['place' => __('giya.quest.too_rough', ['m' => 4000])]);
        $this->assertSame(0, QuestCompletion::count());

        // At the church, precise enough: counts.
        $this->actingAs($this->user)->post($this->url('plan.quests.complete', $stop, ['quest' => 'pray']), self::HERE + ['acc' => 25])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, QuestCompletion::count());

        // A pilgrim cannot turn it off.
        $this->actingAs($this->user)->put(route('admin.passport.place'), ['on' => 0])->assertForbidden();
        $this->assertTrue(\App\Support\Presence::required());

        // The admin turns it off for a demo: works from anywhere.
        $admin = $this->person('admin@example.com');
        $admin->forceFill(['role' => 'admin'])->save();
        $this->actingAs($admin)->get(route('admin.passport', ['view' => 'quests']))->assertOk()
            ->assertSee('Pilgrims must be at the church: On');
        $this->actingAs($admin)->put(route('admin.passport.place'), ['on' => 0])->assertRedirect();
        $this->assertFalse(\App\Support\Presence::required());

        $this->actingAs($this->user)->post($this->url('plan.quests.complete', $stop, ['quest' => 'candle']), $far)
            ->assertSessionHasNoErrors();
        $this->actingAs($this->user)->get($this->url('plan.quests.show', $stop, ['quest' => 'photo']))->assertSee('data-place="0"', false);
        $this->assertSame(2, QuestCompletion::count());

        // And back on.
        $this->actingAs($admin)->put(route('admin.passport.place'), ['on' => 1]);
        $this->assertTrue(\App\Support\Presence::required());
    }

    public function test_one_church_can_change_hide_and_add_its_own_quests(): void
    {
        [$shrine, $other] = $this->trip('Custom', 2);
        $admin = $this->person('admin2@example.com');
        $admin->forceFill(['role' => 'admin'])->save();
        $church = $shrine->church;

        // Rename the candle and hide the prayer, at the shrine only.
        $this->actingAs($admin)->put(route('admin.church-quests.update', [$church, 'candle']), [
            'on' => 1, 'stamps' => 1, 'title' => 'Light a candle at the Cross', 'sub' => 'At the candle stand beside the Cross.',
        ])->assertRedirect();
        $this->actingAs($admin)->put(route('admin.church-quests.update', [$church, 'pray']), ['on' => 0])->assertRedirect();

        // A quest only the shrine has, counting for stamps.
        $this->actingAs($admin)->post(route('admin.badges.store', $church), [
            'title' => 'Take a photo at the site', 'description' => 'At the kiosk.', 'needs_photo' => 1, 'is_required' => 1,
        ])->assertRedirect();
        $own = \App\Models\ChurchBadge::sole();

        $church->refresh();
        $keys = collect(\App\Support\VisitQuests::forStop($shrine->fresh(), $this->user->id))->pluck('key')->all();
        $this->assertSame(['candle', 'photo', 'b'.$own->id], $keys);
        $this->assertContains('b'.$own->id, \App\Support\QuestSetup::stampKeys($church));
        $this->assertNotContains('pray', \App\Support\QuestSetup::stampKeys($church));

        // The other church keeps the usual.
        $this->assertSame(['pray', 'candle', 'photo'], collect(\App\Support\VisitQuests::forStop($other->fresh(), $this->user->id))->pluck('key')->all());

        // The pilgrim sees the shrine's own wording and quest, and can do it there.
        $this->actingAs($this->user)->get($this->url('plan.quests', $shrine))->assertOk()
            ->assertSee('Light a candle at the Cross')->assertSee('Take a photo at the site')->assertDontSee(__('giya.quest.pray_plain'));
        $this->actingAs($this->user)->get($this->url('plan.quests.show', $shrine, ['quest' => 'candle']))->assertSee('At the candle stand beside the Cross.');
        $this->actingAs($this->user)->get($this->url('plan.quests.show', $shrine, ['quest' => 'pray']))->assertNotFound();
        $this->actingAs($this->user)->get($this->url('plan.quests.show', $other, ['quest' => 'b'.$own->id]))->assertNotFound();
        $this->actingAs($this->user)->post($this->url('plan.quests.complete', $shrine, ['quest' => 'b'.$own->id]), self::HERE + [
            'photo' => UploadedFile::fake()->image('cross.jpg', 600, 400),
        ])->assertSessionHasNoErrors();
        $this->assertSame('b'.$own->id, QuestCompletion::sole()->quest);

        // The admin panel shows it, and "Use the usual" puts it back.
        $this->actingAs($admin)->getJson(route('admin.destinations.panel', $church))->assertOk()
            ->assertJsonPath('passport.every.1.title', 'Light a candle at the Cross')
            ->assertJsonPath('passport.every.0.on', false);
        $this->actingAs($admin)->put(route('admin.church-quests.update', [$church, 'candle']), ['usual' => 1]);
        $this->assertSame(__('giya.quest.candle_t'), \App\Support\QuestSetup::title('candle', [], $church->fresh()));

        // A pilgrim cannot change it.
        $this->actingAs($this->user)->put(route('admin.church-quests.update', [$church, 'candle']), ['on' => 0])->assertForbidden();
    }

    public function test_quests_sent_by_the_upload_script_get_json_answers(): void
    {
        [$stop] = $this->trip();

        // Refused: why, for the page to show.
        $this->actingAs($this->user)->postJson($this->url('plan.quests.complete', $stop, ['quest' => 'pray']), ['lat' => 10.45, 'lng' => 123.75])
            ->assertStatus(422)->assertJsonPath('message', __('giya.quest.not_there', ['church' => $stop->church->name]));
        $this->actingAs($this->user)->get($this->url('plan.quests', $stop))->assertDontSee(__('giya.quest.not_there', ['church' => $stop->church->name]));

        // Saved: where to go next.
        $res = $this->actingAs($this->user)->postJson($this->url('plan.quests.complete', $stop, ['quest' => 'pray']), self::HERE)->assertOk();
        $this->assertNotEmpty($res->json('redirect'));
        $this->assertSame(1, QuestCompletion::count());

        // Sent later from the phone's waiting list: a photo, at the church where it was taken.
        $this->actingAs($this->user)->withHeader('X-Giya-Later', '1')
            ->postJson($this->url('plan.quests.complete', $stop, ['quest' => 'photo']), self::HERE + [
                'photo' => UploadedFile::fake()->image('photo.jpg', 1600, 1200), 'taken_at' => now()->subMinutes(40)->toIso8601String(),
            ])->assertOk();
        $this->assertSame(2, QuestCompletion::count());
    }
}

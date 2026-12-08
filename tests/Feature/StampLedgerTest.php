<?php

namespace Tests\Feature;

use App\Models\CardStamp;
use App\Models\Church;
use App\Models\ChurchCategory;
use App\Models\Itinerary;
use App\Models\ItineraryStop;
use App\Models\ItineraryType;
use App\Models\PassportBadge;
use App\Models\TripStory;
use App\Models\User;
use App\Support\PilgrimPassport;
use App\Support\StampCard;
use App\Support\StampLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Where card stamps come from: 2 for a finished trip of 4+ churches with
 * its quests (one pair a week), 1 per passport event; and trip stories.
 */
class StampLedgerTest extends TestCase
{
    /** At the test churches (10.3, 123.9): visit quests need the phone there. */
    private const HERE = ['lat' => 10.3, 'lng' => 123.9];

    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-09 15:00:00', 'Asia/Manila'));   // a Wednesday
        $this->user = User::create([
            'name' => 'Juan Cruz', 'email' => 'juan@example.com', 'password_hash' => bcrypt('x'),
            'role' => 'devotee', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** A finished trip of this many churches; with $quests, all three visit quests at each. */
    private function trip(int $churches, bool $quests = true, string $type = 'Custom'): Itinerary
    {
        $cat = ChurchCategory::firstOrCreate(['name' => 'Church'], ['created_at' => now(), 'updated_at' => now()]);
        $t = ItineraryType::firstOrCreate(['name' => $type], ['is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $trip = Itinerary::create(['user_id' => $this->user->id, 'itinerary_type_id' => $t->id, 'name' => $type.' trip '.uniqid(),
            'status' => 'Completed', 'created_at' => now(), 'updated_at' => now()]);

        for ($i = 0; $i < $churches; $i++) {
            $c = Church::create(['name' => 'Church '.uniqid(), 'category_id' => $cat->id, 'location' => 'Cebu',
                'latitude' => 10.3, 'longitude' => 123.9, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            ItineraryStop::create(['itinerary_id' => $trip->id, 'church_id' => $c->id, 'stop_order' => $i + 1,
                'is_visited' => true, 'visited_at' => now()]);
            foreach ($quests ? StampLedger::TRIP_QUESTS : ['pray'] as $q) {
                PassportBadge::create(['user_id' => $this->user->id, 'church_id' => $c->id, 'badge' => $q,
                    'photo_url' => $q === 'photo' ? '/p.jpg' : null, 'completed_at' => now()]);
            }
        }

        return $trip;
    }

    public function test_a_finished_trip_of_four_churches_with_its_quests_gives_two_stamps(): void
    {
        $this->trip(4);
        StampLedger::sync($this->user);

        $this->assertSame(2, CardStamp::where('source', 'trip')->count());
        $this->assertSame(2, StampCard::for($this->user)['total']);
    }

    public function test_quests_missing_at_one_church_mean_no_stamps_yet(): void
    {
        $trip = $this->trip(4, quests: false);
        StampLedger::sync($this->user);

        $this->assertSame(0, CardStamp::count());
        $this->assertCount(4, StampLedger::tripStatus($trip)['missing']);
    }

    public function test_three_churches_are_not_enough(): void
    {
        $this->trip(3);
        StampLedger::sync($this->user);

        $this->assertSame(0, CardStamp::count());
    }

    public function test_a_visita_counts_the_same_and_trips_share_one_pair_a_week(): void
    {
        $this->trip(7, type: 'Visita Iglesia');
        $this->trip(4);
        StampLedger::sync($this->user);
        StampLedger::sync($this->user);

        $this->assertSame(2, CardStamp::where('source', 'trip')->count(), 'One pair a week, however many trips.');

        // Next week, a new trip earns again; last week's second trip does not carry over.
        Carbon::setTestNow(Carbon::parse('2026-12-16 15:00:00', 'Asia/Manila'));
        StampLedger::sync($this->user);
        $this->assertSame(2, CardStamp::where('source', 'trip')->count());

        $this->trip(4);
        StampLedger::sync($this->user);
        $this->assertSame(4, CardStamp::where('source', 'trip')->count());
    }

    /** A trip stamp is named after the itinerary, not after each church. */
    public function test_the_stamp_list_names_the_itinerary_not_its_churches(): void
    {
        $trip = $this->trip(4, type: 'Visita Iglesia');
        StampLedger::sync($this->user);

        $html = $this->actingAs($this->user)->get(route('profile'))->assertOk()->getContent();
        // Only the My stamps list; Recent Visits further down names churches.
        $html = substr($html, strpos($html, 'id="ppStamps"'));
        $html = substr($html, 0, strpos($html, '</section>'));
        $this->assertStringContainsString(e($trip->name), $html);
        $this->assertStringContainsString(trans_choice('giya.book.trip_stamps', 2, ['count' => 2]), $html);
        $this->assertStringNotContainsString(e($trip->stops()->first()->church->name), $html);
    }

    public function test_a_finished_event_gives_one_stamp(): void
    {
        $this->assertTrue(StampLedger::addEvent($this->user, 7));
        $this->assertFalse(StampLedger::addEvent($this->user, 7), 'Once per event.');

        $this->assertSame(1, StampCard::for($this->user)['total']);
    }

    public function test_a_trip_story_is_shared_at_once_and_the_admin_can_edit_or_remove_it(): void
    {
        $trip = $this->trip(4);

        $this->actingAs($this->user)->get(route('plan.story', $trip))->assertOk()->assertSee(__('giya.story.title'));
        $this->actingAs($this->user)->post(route('plan.story.save', $trip), ['title' => 'Three churches in Liloan',
            'body' => 'We started at dawn and lit candles for Lola at every church. The bells at the last one were beautiful.'])
            ->assertRedirect(route('plan.story', $trip));

        $story = TripStory::sole();
        $this->assertSame('Approved', $story->status, 'Shared at once.');
        $church = $trip->stops()->first()->church;
        $this->actingAs($this->user)->get(route('churches.show', $church))->assertSee('Three churches in Liloan');
        $this->assertTrue(collect(PilgrimPassport::badges($this->user))->firstWhere('key', 'story_1')['earned']);

        $admin = $this->adminUser();
        $this->actingAs($admin)->get(route('admin.stories'))->assertOk()->assertSee('Three churches in Liloan');
        $this->actingAs($admin)->patch(route('admin.stories.update', $story), ['title' => 'Four churches in Liloan', 'body' => $story->body])->assertRedirect();
        $this->assertSame('Four churches in Liloan', $story->fresh()->title);

        $this->actingAs($admin)->patch(route('admin.stories.update', $story), ['status' => 'Rejected'])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->patch(route('admin.stories.update', $story), ['status' => 'Rejected', 'reason' => 'Names a private person'])->assertRedirect();
        $this->assertSame('Rejected', $story->fresh()->status);
        // Gone from the church page (seen by someone else; the author's bell still names it).
        $this->actingAs($admin)->get(route('churches.show', $church))->assertDontSee('Four churches in Liloan</', false);
    }

    public function test_a_story_needs_a_few_sentences_and_a_finished_trip_of_your_own(): void
    {
        $trip = $this->trip(4);
        $this->actingAs($this->user)->post(route('plan.story.save', $trip), ['title' => 'Short', 'body' => 'Nice.'])
            ->assertSessionHasErrors('body');

        $other = User::create(['name' => 'Other', 'email' => 'o@example.com', 'password_hash' => bcrypt('x'),
            'role' => 'devotee', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($other)->get(route('plan.story', $trip))->assertForbidden();
    }

    /** From the end-of-trip sheet a short story is fine: back to the trip with the thank-you, a badge later, no stamps. */
    public function test_sharing_from_the_sheet_returns_to_the_trip_and_gives_no_stamps(): void
    {
        $trip = $this->trip(3);   // too few churches for stamps

        $this->actingAs($this->user)->post(route('plan.story.save', $trip),
            ['title' => 'Demo', 'body' => 'it made my itinerary organized', 'from' => 'sheet'])
            ->assertRedirect(route('plan.show', $trip))->assertSessionHas('story_sent');

        $this->assertSame('Approved', TripStory::sole()->status);
        $this->assertSame(0, CardStamp::count());

        $this->actingAs($this->user)->withSession(['story_sent' => true])->get(route('plan.show', $trip))->assertOk()
            ->assertSee(__('giya.story.sent_badge'))
            ->assertSee(__('giya.book.trip_no_min', ['min' => 4]));
    }

    /** Quests recorded on the trip itself count, even with no passport copy. */
    public function test_quests_in_the_trip_record_count_for_the_stamps(): void
    {
        $trip = $this->trip(4, quests: false);   // only 'pray' on the passport pages
        foreach ($trip->stops()->get() as $stop) {
            foreach (['candle', 'photo'] as $q) {
                \App\Models\QuestCompletion::create(['user_id' => $this->user->id, 'itinerary_stop_id' => $stop->id,
                    'church_id' => $stop->church_id, 'quest' => $q, 'completed_at' => now()]);
            }
        }

        StampLedger::sync($this->user);
        $this->assertSame(2, CardStamp::where('source', 'trip')->count());
    }

    /** A finished trip without its stamps lists the churches and the quests left. */
    public function test_the_end_of_trip_window_lists_what_is_missing(): void
    {
        $trip = $this->trip(4, quests: false);
        $church = $trip->stops()->first()->church;

        $this->actingAs($this->user)->get(route('plan.show', [$trip, 'rate' => 1]))->assertOk()
            ->assertSee('rate-missing', false)->assertSee($church->name)->assertSee(__('giya.quest.candle_t'));

        $this->actingAs($this->user)->get(route('profile'))->assertOk()->assertSee(e($trip->name), false);
    }

    /** A finished trip offers Complete pilgrimage, which opens the end-of-trip window. */
    public function test_a_finished_trip_has_a_complete_button(): void
    {
        $trip = $this->trip(4);
        $html = $this->actingAs($this->user)->get(route('plan.show', $trip))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/class="[^"]*ap-complete(?![^"]*d-none)[^"]*" id="completeBtn"/', $html);
        $this->assertStringContainsString(__('giya.plan.complete_btn'), $html);
        $this->assertStringContainsString('id="rateModal"', $html);
    }

    private function adminUser(): User
    {
        return User::firstOrCreate(['email' => 'admin@example.com'], ['name' => 'Admin', 'password_hash' => bcrypt('x'),
            'role' => 'admin', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** An admin's own quest shows at every church, and "For stamps" makes the trip wait for it. */
    public function test_an_admin_quest_shows_on_visit_quests_and_can_count_for_stamps(): void
    {
        $this->actingAs($this->adminUser())->post(route('admin.passport.quests.store'), [
            'title' => 'Greet the parish priest', 'is_required' => '1', 'is_active' => '1',
        ])->assertRedirect();
        $quest = \App\Models\PassportQuest::sole();

        $trip = $this->trip(4);   // pray, candle, photo done everywhere
        $stop = $trip->stops()->first();
        $this->actingAs($this->user)->get(route('plan.quests', [$trip, $stop]))->assertOk()
            ->assertSee('Greet the parish priest')->assertSee(__('giya.quest.for_stamps'));

        StampLedger::sync($this->user);
        $this->assertSame(0, CardStamp::count(), 'The priest is still to greet at every church.');

        foreach ($trip->stops()->get() as $s) {
            $this->actingAs($this->user)->get(route('plan.quests.show', [$trip, $s, $quest->key()]))->assertOk()->assertSee(__('giya.quest.did_it'));
            $this->actingAs($this->user)->post(route('plan.quests.complete', [$trip, $s, $quest->key()]), self::HERE)->assertRedirect();
        }
        $this->assertSame(2, CardStamp::where('source', 'trip')->count());
    }

    /** A built-in quest can be renamed, hidden, or no longer counted for stamps. */
    public function test_an_admin_renames_hides_and_uncounts_a_built_in_quest(): void
    {
        $admin = $this->adminUser();
        $this->actingAs($admin)->put(route('admin.passport.quests.builtin', 'candle'),
            ['title' => 'Light a votive candle', 'on' => '1'])->assertRedirect();   // no "stamps": not counted
        $this->actingAs($admin)->put(route('admin.passport.quests.builtin', 'photo'), ['on' => '0'])->assertRedirect();

        $this->assertSame(['pray'], \App\Support\QuestSetup::stampKeys());

        $trip = $this->trip(4, quests: false);   // only pray done
        $stop = $trip->stops()->first();
        $html = $this->actingAs($this->user)->get(route('plan.quests', [$trip, $stop]))->assertOk()->getContent();
        $this->assertStringContainsString('Light a votive candle', $html);
        $this->assertStringNotContainsString(route('plan.quests.show', [$trip, $stop, 'photo']), $html, 'The photo quest is hidden.');
        $this->actingAs($this->user)->get(route('plan.quests.show', [$trip, $stop, 'photo']))->assertNotFound();

        StampLedger::sync($this->user);
        $this->assertSame(2, CardStamp::where('source', 'trip')->count(), 'Only the prayer counts now.');

        $this->actingAs($admin)->get(route('admin.passport', ['view' => 'quests']))->assertOk()
            ->assertSee('Light a votive candle')->assertSee('For stamps');
    }

    public function test_the_last_shown_quest_cannot_be_hidden(): void
    {
        $admin = $this->adminUser();
        foreach (['candle', 'highlight', 'photo'] as $k) {
            $this->actingAs($admin)->put(route('admin.passport.quests.builtin', $k), ['on' => '0']);
        }
        $this->actingAs($admin)->put(route('admin.passport.quests.builtin', 'pray'), ['on' => '0'])->assertSessionHasErrors('on');
        $this->assertTrue(\App\Support\QuestSetup::builtIn()['pray']['on']);
    }

    /** A pilgrim removes their own visit photo; an admin removes one with a reason. */
    public function test_visit_photos_can_be_removed_by_the_pilgrim_and_an_admin(): void
    {
        $trip = $this->trip(2);
        $stops = $trip->stops()->get();
        $make = fn ($stop) => \App\Models\PassportBadge::updateOrCreate(
            ['user_id' => $this->user->id, 'church_id' => $stop->church_id, 'badge' => 'photo'],
            ['photo_url' => '/uploads/x'.$stop->id.'.jpg', 'completed_at' => now()]);
        [$mine, $flagged] = [$make($stops[0]), $make($stops[1])];

        $this->actingAs($this->user)->get(route('profile', ['tab' => 'stamps']))->assertOk()
            ->assertSee(route('profile.photos.remove', $mine), false);

        // Someone else's photo is not theirs to remove.
        $other = User::create(['name' => 'Other', 'email' => 'o@example.com', 'password_hash' => bcrypt('x'), 'role' => 'devotee', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($other)->delete(route('profile.photos.remove', $mine))->assertNotFound();

        $this->actingAs($this->user)->delete(route('profile.photos.remove', $mine))->assertRedirect();
        $this->assertNull($mine->fresh()->photo_url);
        $this->assertTrue($mine->fresh()->exists, 'The quest stays done.');

        $admin = $this->adminUser();
        $this->actingAs($admin)->get(route('admin.passport', ['view' => 'photos']))->assertOk()
            ->assertSee(route('admin.passport.photos.remove', $flagged), false)
            ->assertDontSee(route('admin.passport.photos.remove', $mine), false);
        $this->actingAs($admin)->delete(route('admin.passport.photos.remove', $flagged), ['reason' => 'Shows another person'])->assertRedirect();

        $this->assertNull($flagged->fresh()->photo_url);
        $this->assertSame(1, \App\Models\Notification::where('user_id', $this->user->id)->where('title', __('giya.photos.removed_title'))->count());
        $this->actingAs($this->user)->delete(route('admin.passport.photos.remove', $flagged), ['reason' => 'x'])->assertStatus(403);
    }

    /** Right after the last church, the trip's map pops "You earned a stamp!" before the end-of-trip window. */
    public function test_the_trip_map_pops_the_earned_window_after_the_last_church(): void
    {
        $trip = $this->trip(4);
        StampLedger::sync($this->user);
        $this->assertSame(2, CardStamp::where('source', 'trip')->whereNull('seen_at')->count());

        // The last church's page shows the stamps but leaves the pop-up for the map.
        $last = $trip->stops()->orderByDesc('stop_order')->first();
        $this->actingAs($this->user)->get(route('plan.quests.stamp', [$trip, $last]))->assertOk();
        $this->assertSame(2, CardStamp::where('source', 'trip')->whereNull('seen_at')->count());

        $this->actingAs($this->user)->get(route('plan.show', [$trip, 'rate' => 1]))->assertOk()
            ->assertSee('id="earnedModal"', false)
            ->assertSee(trans_choice('giya.book.earned_trip', 2, ['name' => $trip->name, 'count' => 2]))
            ->assertSee(__('giya.hub.continue'));

        // Once seen, it does not come back.
        $this->actingAs($this->user)->get(route('plan.show', [$trip, 'rate' => 1]))->assertDontSee('id="earnedModal"', false);
    }

    /** Admin > Faith Quests > Finished trips: each trip, its stamps, and remove or give back. */
    public function test_the_admin_sees_finished_trips_and_their_stamps(): void
    {
        $good = $this->trip(4);
        $short = $this->trip(3);
        StampLedger::sync($this->user);
        $admin = $this->adminUser();

        $this->actingAs($admin)->get(route('admin.passport', ['view' => 'trips']))->assertOk()
            ->assertSee($good->name)->assertSee('2 stamps')
            ->assertSee($short->name)->assertSee('fewer than 4 churches');

        $this->actingAs($admin)->patch(route('admin.passport.trips.remove', $good->id), ['reason' => 'Done on someone else\'s phone'])->assertRedirect();
        $this->assertSame(0, CardStamp::kept()->where('source', 'trip')->count());
        $this->actingAs($admin)->get(route('admin.passport', ['view' => 'trips']))->assertSee('Done on someone else');

        $this->actingAs($admin)->patch(route('admin.passport.trips.restore', $good->id))->assertRedirect();
        $this->assertSame(2, CardStamp::kept()->where('source', 'trip')->count());
        $this->actingAs($this->user)->patch(route('admin.passport.trips.remove', $good->id), ['reason' => 'x'])->assertStatus(403);
    }

    /** A trip that missed out on its stamps (the week's pair was given) can get them by hand. */
    public function test_the_admin_gives_or_changes_a_trips_stamps_past_the_weekly_limit(): void
    {
        $first = $this->trip(4);
        $second = $this->trip(4);
        StampLedger::sync($this->user);
        $this->assertSame(2, CardStamp::kept()->where('source', 'trip')->count(), 'One pair a week.');
        $missed = CardStamp::where('source_id', $first->id)->exists() ? $second : $first;

        $admin = $this->adminUser();
        $this->actingAs($admin)->get(route('admin.passport', ['view' => 'trips']))->assertOk()
            ->assertSee(route('admin.passport.trips.stamps', $missed->id), false)->assertSee('Give');

        $this->actingAs($admin)->patch(route('admin.passport.trips.stamps', $missed->id), ['stamps' => 2, 'reason' => 'Three trips that week'])->assertRedirect();
        $this->assertSame(4, CardStamp::kept()->where('source', 'trip')->count());
        $this->assertSame(1, \App\Models\Notification::where('user_id', $this->user->id)
            ->where('title', trans_choice('giya.ledger.trip_set_title', 2, ['trip' => $missed->name, 'count' => 2]))->count());

        $this->actingAs($admin)->patch(route('admin.passport.trips.stamps', $missed->id), ['stamps' => 3])->assertRedirect();
        $this->assertSame(3, CardStamp::kept()->where('source', 'trip')->where('source_id', $missed->id)->count());

        // A later sync does not undo it.
        StampLedger::sync($this->user);
        $this->assertSame(5, CardStamp::kept()->where('source', 'trip')->count());
    }
}

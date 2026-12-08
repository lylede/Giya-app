<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\ChurchCategory;
use App\Models\Feedback;
use App\Models\Itinerary;
use App\Models\ItineraryStop;
use App\Models\ItineraryType;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** An automatic check-in leaves "You have arrived" in the bell; Undo takes it back out. */
class ArrivalNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private array $stops = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name' => 'Lyle', 'email' => 'lyle@example.com', 'password_hash' => bcrypt('secret'),
            'role' => 'devotee', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $cat  = ChurchCategory::firstOrCreate(['name' => 'Church'], ['created_at' => now(), 'updated_at' => now()]);
        $type = ItineraryType::firstOrCreate(['name' => 'Custom'], ['is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $trip = Itinerary::create([
            'user_id' => $this->user->id, 'itinerary_type_id' => $type->id, 'name' => 'Liloan Pilgrimage',
            'status' => 'Upcoming', 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (['San Fernando Rey Parish', 'San Sebastian Martyr Church'] as $i => $name) {
            $church = Church::create([
                'name' => $name, 'category_id' => $cat->id, 'location' => 'Cebu',
                'latitude' => 10.4, 'longitude' => 124.0, 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->stops[] = $stop = ItineraryStop::create([
                'itinerary_id' => $trip->id, 'church_id' => $church->id, 'stop_order' => $i + 1, 'is_visited' => false,
            ]);

            // A stop is marked after at least one visit quest (VisitQuests).
            \App\Models\QuestCompletion::create([
                'user_id' => $this->user->id, 'itinerary_stop_id' => $stop->id, 'church_id' => $church->id, 'quest' => 'pray',
            ]);
        }
    }

    public function test_an_automatic_check_in_notifies_with_the_next_church(): void
    {
        $this->actingAs($this->user)
            ->postJson(route('plan.stop.visited'), ['stop_id' => $this->stops[0]->id, 'auto' => true])
            ->assertOk();

        $note = Notification::where('user_id', $this->user->id)->sole();
        $this->assertSame(__('giya.plan.arrive_note_title', ['church' => 'San Fernando Rey Parish']), $note->title);
        $this->assertStringContainsString('San Sebastian Martyr Church', $note->message);
        $this->assertFalse($note->is_read);

        // It is what the bell reads.
        $this->actingAs($this->user)->getJson('/notifications')->assertJsonPath('unread', 1);
    }

    public function test_the_last_stop_says_the_trip_is_done(): void
    {
        foreach ($this->stops as $stop) {
            $this->actingAs($this->user)->postJson(route('plan.stop.visited'), ['stop_id' => $stop->id, 'auto' => true]);
        }

        $last = Notification::where('dedupe_key', 'arrive:'.$this->stops[1]->id)->sole();
        $this->assertStringContainsString('Liloan Pilgrimage', $last->message);
    }

    public function test_marking_by_hand_does_not_notify(): void
    {
        $this->actingAs($this->user)
            ->postJson(route('plan.stop.visited'), ['stop_id' => $this->stops[0]->id])
            ->assertOk();

        $this->assertSame(0, Notification::count(), 'The devotee pressed the button; they know.');
    }

    public function test_undo_removes_the_arrival_note(): void
    {
        $this->actingAs($this->user)->postJson(route('plan.stop.visited'), ['stop_id' => $this->stops[0]->id, 'auto' => true]);
        $this->actingAs($this->user)->postJson(route('plan.stop.visited'), ['stop_id' => $this->stops[0]->id, 'undo' => true])->assertOk();

        $this->assertSame(0, Notification::count());
    }

    /* ── Rate your pilgrimage ─────────────────────────────────────────── */

    private function finishTrip(): void
    {
        foreach ($this->stops as $stop) {
            $this->actingAs($this->user)->postJson(route('plan.stop.visited'), ['stop_id' => $stop->id]);
        }
    }

    public function test_finishing_a_trip_leaves_a_rate_reminder_in_the_bell(): void
    {
        $this->finishTrip();

        $note = Notification::where('dedupe_key', 'rate:'.$this->stops[0]->itinerary_id)->sole();
        $this->assertSame(__('giya.plan.rate_note_title', ['trip' => 'Liloan Pilgrimage']), $note->title);
        $this->assertStringContainsString('rate=1', $note->url);

        // The link opens the trip with the rating sheet ready.
        $html = $this->actingAs($this->user)->get($note->url)->assertOk()->getContent();
        $this->assertStringContainsString('id="rateModal"', $html);
        $this->assertStringContainsString('if (true) {', $html);
        $this->assertStringContainsString('setTimeout(openRate', $html);
    }

    public function test_comments_are_saved_and_wait_for_an_admin(): void
    {
        $this->finishTrip();
        $trip = $this->stops[0]->itinerary_id;

        $this->actingAs($this->user)->postJson(route('plan.comments', $trip), ['comments' => [
            $this->stops[0]->id => '   ',
            $this->stops[1]->id => 'Crowded but beautiful.',
        ]])->assertOk()->assertJsonPath('saved', 1);

        // A blank box is not a comment; a written one waits for an admin.
        $this->assertSame(0, Feedback::where('church_id', $this->stops[0]->church_id)->count());
        $this->assertSame('Approved', Feedback::where('church_id', $this->stops[1]->church_id)->value('status'));

        // And the reminder has gone from the bell.
        $this->assertSame(0, Notification::where('dedupe_key', 'rate:'.$trip)->count());

        // Writing again updates rather than duplicates.
        $this->actingAs($this->user)->postJson(route('plan.comments', $trip), ['comments' => [
            $this->stops[1]->id => 'Beautiful, and quieter at dawn.',
        ]])->assertOk();
        $this->assertSame(1, Feedback::count());
        $this->assertSame('Beautiful, and quieter at dawn.', Feedback::value('comment'));
    }

    public function test_churches_have_no_star_rating_any_more(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('feedback', 'rating'));
        $this->assertArrayNotHasKey('rating', $this->stops[0]->church->toArray());
    }

    public function test_someone_else_cannot_comment_on_your_trip(): void
    {
        $this->finishTrip();
        $other = User::create([
            'name' => 'Other', 'email' => 'other@example.com', 'password_hash' => bcrypt('secret'),
            'role' => 'devotee', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($other)->postJson(route('plan.comments', $this->stops[0]->itinerary_id), ['comments' => [
            $this->stops[0]->id => 'Not my trip.',
        ]])->assertForbidden();
    }

    /* ── Saved Itineraries ────────────────────────────────────────────── */

    public function test_plan_links_to_saved_itineraries_instead_of_listing_trips(): void
    {
        $html = $this->actingAs($this->user)->get(route('plan.hub'))->assertOk()->getContent();

        $this->assertStringContainsString('class="hub-saved"', $html);
        $this->assertStringContainsString(__('giya.hub.saved_count', ['count' => 1]), $html);
        $this->assertStringNotContainsString(__('giya.hub.your_trips'), $html, 'The list lives on Saved Itineraries now.');
    }

    public function test_saved_itineraries_groups_trips_and_shows_your_comments(): void
    {
        $this->finishTrip();
        $trip = $this->stops[0]->itinerary_id;
        $this->actingAs($this->user)->postJson(route('plan.comments', $trip), ['comments' => [
            $this->stops[0]->id => 'Peaceful.', $this->stops[1]->id => 'Lovely choir.',
        ]]);

        $html = $this->actingAs($this->user)->get(route('plan.index', ['trip' => $trip]))->assertOk()->getContent();

        $this->assertStringContainsString(__('giya.plan.my_title'), $html);
        $this->assertStringContainsString(e(trans_choice('giya.hub.you_commented', 2)), $html);
        $this->assertStringContainsString('id="trip-'.$trip.'" class="card saved-card is-highlight"', $html, 'The trip just commented on is outlined.');
    }

    public function test_after_rating_the_button_opens_saved_itineraries(): void
    {
        $html = $this->actingAs($this->user)->get(route('plan.show', $this->stops[0]->itinerary_id))->getContent();

        $this->assertStringContainsString(e(route('plan.index', ['trip' => $this->stops[0]->itinerary_id])), $html);
        $this->assertStringContainsString(__('giya.hub.view_saved'), $html);
    }

    public function test_the_end_of_trip_screen_asks_only_for_the_trip_experience(): void
    {
        $this->finishTrip();
        $trip = $this->stops[0]->itinerary_id;

        $this->actingAs($this->user)->get(route('plan.show', $trip))->assertOk()
            ->assertSee(__('giya.story.sheet_ask'))
            ->assertSee(route('plan.story.save', $trip), false)
            ->assertDontSee(__('giya.plan.rate_app'))
            ->assertDontSee('id="rateList"', false);

        // The older endpoint still accepts GIYA feedback from apps that call it.

        // GIYA only, no church comments: still accepted.
        $this->actingAs($this->user)->postJson(route('plan.comments', $trip), [
            'comments' => [],
            'app'     => ['rating' => 4, 'comment' => 'The route was easy to follow.'],
        ])->assertOk()->assertJsonPath('app', true)->assertJsonPath('saved', 0);

        $row = \App\Models\AppFeedback::sole();
        $this->assertSame([4, 'trip', 'The route was easy to follow.'], [$row->rating, $row->topic, $row->comment]);
        $this->assertSame(0, Notification::where('dedupe_key', 'rate:'.$trip)->count());

        // Both together.
        $this->actingAs($this->user)->postJson(route('plan.comments', $trip), [
            'comments' => [$this->stops[0]->id => 'A quiet place to pray.'],
            'app'     => ['rating' => 5],
        ])->assertOk()->assertJsonPath('saved', 1)->assertJsonPath('app', true);

        $this->assertSame(2, \App\Models\AppFeedback::count());
    }
}

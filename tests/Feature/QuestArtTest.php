<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\ChurchBadge;
use App\Models\ChurchCategory;
use App\Models\PassportEvent;
use App\Models\PassportQuest;
use App\Models\User;
use App\Support\QuestArt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The drawn icon an administrator picks for a quest or event task, and the
 * default when none is picked: a camera for a photo, otherwise a pennant
 * (quests) or a star (event tasks).
 */
class QuestArtTest extends TestCase
{
    use RefreshDatabase;

    private const PRIEST = 'M22.4 25.8h3.2v3.2h-3.2z';   // the priest's collar

    private const PENNANT = 'M27 11.5v4M25 13.5h4';     // the cross on the pennant

    private const STAR = 'M24 4l2.6 15.4L40 22';         // the star's long rays

    private User $admin;

    private User $user;

    private Church $church;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->person('admin@example.com', 'admin');
        $this->user = $this->person('pilgrim@example.com', 'devotee');
        $cat = ChurchCategory::create(['name' => 'Church']);
        $this->church = Church::create(['name' => 'Santo Niño', 'category_id' => $cat->id, 'location' => 'Cebu',
            'latitude' => 10.29, 'longitude' => 123.9, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function person(string $email, string $role): User
    {
        return User::create(['name' => ucfirst($role), 'email' => $email, 'password_hash' => bcrypt('secret'),
            'role' => $role, 'status' => 'Active', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_defaults_follow_the_photo_and_the_kind(): void
    {
        $this->assertSame('photo', QuestArt::pick(null, true));
        $this->assertSame('flag', QuestArt::pick(null, false));
        $this->assertSame('star', QuestArt::pick('', false, 'star'));
        $this->assertSame('bell', QuestArt::pick('bell', true));
        $this->assertSame('flag', QuestArt::pick('not-an-icon', false));

        $this->assertSame('flag', (new PassportQuest(['needs_photo' => false]))->art());
        $this->assertSame('photo', (new ChurchBadge(['needs_photo' => true]))->art());
        $this->assertSame('star', (new \App\Models\PassportEventTask(['needs_photo' => false]))->art());
    }

    public function test_admin_picks_an_icon_for_a_quest_for_every_church(): void
    {
        $this->actingAs($this->admin)->get(route('admin.passport'))->assertOk()
            ->assertSee('id="artChoices"', false)->assertSee('giya-art-picker.js', false);

        $this->actingAs($this->admin)->post(route('admin.passport.quests.store'), [
            'title' => 'Greet the parish priest', 'icon' => 'priest', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('priest', PassportQuest::first()->icon);

        $this->actingAs($this->admin)->post(route('admin.passport.quests.store'), [
            'title' => 'Bad icon', 'icon' => 'rocket', 'is_active' => 1,
        ])->assertSessionHasErrors('icon');
    }

    public function test_admin_picks_an_icon_for_a_churchs_own_quest_or_leaves_the_default(): void
    {
        $this->actingAs($this->admin)->post(route('admin.badges.store', $this->church), [
            'title' => 'Light a candle at the cross', 'icon' => 'cross', 'needs_photo' => 1,
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.badges.store', $this->church), [
            'title' => 'Touch the old bell', 'icon' => '',
        ])->assertSessionHasNoErrors();

        $this->assertSame('cross', ChurchBadge::where('title', 'like', 'Light%')->first()->art());
        $this->assertNull(ChurchBadge::where('title', 'like', 'Touch%')->first()->icon);
        $this->assertSame('flag', ChurchBadge::where('title', 'like', 'Touch%')->first()->art());
    }

    public function test_event_tasks_keep_their_icons_and_default_to_a_star(): void
    {
        $this->actingAs($this->admin)->post(route('admin.passport.events.store'), [
            'title' => 'Selfie with the priest', 'starts_on' => today()->toDateString(), 'ends_on' => today()->addWeek()->toDateString(),
            'stamps' => 1, 'is_active' => 1,
            'tasks' => [['title' => 'Selfie', 'needs_photo' => 1, 'icon' => 'priest'], ['title' => 'Ring the bell', 'icon' => '']],
        ])->assertSessionHasNoErrors();

        $event = PassportEvent::with('tasks')->first();
        $this->assertSame(['priest', 'star'], $event->tasks->map->art()->all());

        $this->actingAs($this->user)->get(route('passport.event', $event))->assertOk()
            ->assertSee(self::PRIEST, false)->assertSee(self::STAR, false)->assertDontSee('@include', false);
    }

    public function test_pilgrims_see_the_picked_icon_on_the_quest_screens(): void
    {
        PassportQuest::create(['title' => 'Greet the parish priest', 'icon' => 'priest', 'needs_photo' => false, 'is_active' => true]);
        ChurchBadge::create(['church_id' => $this->church->id, 'title' => 'Walk to the shrine', 'needs_photo' => false]);

        $this->actingAs($this->user)->get(route('passport.page', $this->church))->assertOk()
            ->assertSee(self::PRIEST, false)->assertSee(self::PENNANT, false)->assertDontSee('@include', false);

        $type = \App\Models\ItineraryType::create(['name' => 'Visita Iglesia']);
        $trip = \App\Models\Itinerary::create(['user_id' => $this->user->id, 'itinerary_type_id' => $type->id, 'name' => 'Trip',
            'status' => 'Upcoming', 'created_at' => now(), 'updated_at' => now()]);
        $stop = \App\Models\ItineraryStop::create(['itinerary_id' => $trip->id, 'church_id' => $this->church->id, 'stop_order' => 1, 'is_visited' => false]);

        $this->actingAs($this->user)->get(route('plan.quests', [$trip, $stop]))->assertOk()
            ->assertSee(self::PRIEST, false)->assertSee(self::PENNANT, false)->assertDontSee('@include', false);
    }
}

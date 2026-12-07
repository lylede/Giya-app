<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\ChurchCategory;
use App\Models\ChurchStamp;
use App\Models\Notification;
use App\Models\PassportEvent;
use App\Models\PassportEventCompletion;
use App\Models\PassportQuest;
use App\Models\StampReward;
use App\Models\User;
use App\Support\PassportBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * The "You earned this stamp" window, quests for every church, and passport
 * events (a scavenger hunt, a selfie with the priest) set by admins.
 */
class PassportEventsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $admin;

    private Church $church;

    private array $here = ['lat' => 10.2945, 'lng' => 123.9021];

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->person('pilgrim@example.com', 'devotee');
        $this->admin = $this->person('admin@example.com', 'admin');
        $cat = ChurchCategory::create(['name' => 'Basilica']);
        $this->church = Church::create([
            'name' => 'Basilica del Santo Niño', 'category_id' => $cat->id, 'location' => 'Cebu', 'municipality' => 'Cebu City',
            'latitude' => 10.2945, 'longitude' => 123.9021, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function person(string $email, string $role): User
    {
        return User::create([
            'name' => ucfirst($role), 'email' => $email, 'password_hash' => bcrypt('secret'),
            'role' => $role, 'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function stampTheChurch(): void
    {
        foreach (['pray', 'candle'] as $k) {
            $this->actingAs($this->user)->post(route('passport.collect', [$this->church, $k]), $this->here);
        }
        $this->actingAs($this->user)->post(route('passport.collect', [$this->church, 'photo']),
            $this->here + ['photo' => UploadedFile::fake()->image('me.jpg', 600, 600)]);
    }

    private function hunt(array $extra = []): PassportEvent
    {
        $this->actingAs($this->admin)->post(route('admin.passport.events.store'), $extra + [
            'title' => 'Photo scavenger hunt', 'starts_on' => today()->toDateString(), 'ends_on' => today()->addWeek()->toDateString(),
            'reward_type' => 'itinerary', 'reward_value' => 3, 'is_active' => '1', 'stamps' => 1,
            'tasks' => [['title' => 'The church bell', 'needs_photo' => '1'], ['title' => 'Say hello to the sacristan', 'needs_photo' => '0']],
        ])->assertRedirect(route('admin.passport'));

        return PassportEvent::latest('id')->first();
    }

    public function test_the_earned_stamp_window_shows_once_on_the_next_page(): void
    {
        $this->stampTheChurch();
        $this->assertNull(ChurchStamp::sole()->seen_at);

        $this->actingAs($this->user)->get(route('home'))->assertOk()
            ->assertSee('id="earnedModal"', false)
            ->assertSee(trans_choice('giya.book.earned_title', 1));

        $this->assertNotNull(ChurchStamp::sole()->fresh()->seen_at);
        $this->actingAs($this->user)->get(route('home'))->assertDontSee('id="earnedModal"', false);
    }

    public function test_opening_the_church_page_counts_as_seeing_the_stamp(): void
    {
        $this->stampTheChurch();
        $this->actingAs($this->user)->get(route('passport.page', $this->church))->assertOk();

        $this->assertNotNull(ChurchStamp::sole()->seen_at);
    }

    public function test_a_quest_for_every_church_appears_on_every_page_and_can_be_required(): void
    {
        $this->actingAs($this->admin)->post(route('admin.passport.quests.store'), [
            'title' => 'Greet the parish priest', 'is_required' => '1', 'is_active' => '1',
        ])->assertRedirect();
        $quest = PassportQuest::sole();

        $this->assertNotNull(PassportBook::find($this->church, $quest->key()));

        $this->stampTheChurch();
        $this->assertSame(0, ChurchStamp::count(), 'The required quest is still to do.');

        $this->actingAs($this->user)->post(route('passport.collect', [$this->church, $quest->key()]), $this->here)->assertSessionHasNoErrors();
        $this->assertSame(1, ChurchStamp::count());
    }

    public function test_finishing_an_event_gives_its_stamp_reward_and_a_note(): void
    {
        $event = $this->hunt();
        [$bell, $hello] = $event->tasks->all();

        $this->actingAs($this->user)->get(route('passport.event', $event))->assertOk()->assertSee('The church bell');

        $this->actingAs($this->user)->post(route('passport.event.collect', [$event, $bell]),
            $this->here + ['photo' => UploadedFile::fake()->image('bell.jpg', 600, 600)])->assertSessionHasNoErrors();
        $this->assertSame(0, PassportEventCompletion::count());

        $this->actingAs($this->user)->post(route('passport.event.collect', [$event, $hello]), $this->here)
            ->assertSessionHas('event_done', true);

        $this->assertSame(1, PassportEventCompletion::count());
        $this->assertSame(3, StampReward::where('event_id', $event->id)->value('value'));
        $this->assertSame(6, \App\Models\Itinerary::limitFor($this->user->id), 'Three more free itineraries.');
        $this->assertSame(1, Notification::where('user_id', $this->user->id)
            ->where('title', __('giya.events.note_title', ['event' => $event->title]))->count());

        // The window shows the event stamp on the next page.
        $this->actingAs($this->user)->get(route('home'))->assertSee('id="earnedModal"', false)->assertSee('Photo scavenger hunt');
    }

    public function test_an_event_task_must_be_done_at_a_church(): void
    {
        $event = $this->hunt();
        $hello = $event->tasks[1];

        $this->actingAs($this->user)->post(route('passport.event.collect', [$event, $hello]), ['lat' => 10.40, 'lng' => 123.80])
            ->assertSessionHasErrors('place');
    }

    public function test_an_event_at_one_church_only_counts_there(): void
    {
        $other = Church::create(['name' => 'Cathedral', 'category_id' => $this->church->category_id, 'location' => 'Cebu',
            'latitude' => 10.2955, 'longitude' => 123.9055, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        $event = $this->hunt(['church_id' => $other->id, 'title' => 'Selfie with the priest',
            'tasks' => [['title' => 'Selfie with the priest', 'needs_photo' => '0']]]);

        $this->actingAs($this->user)->post(route('passport.event.collect', [$event, $event->tasks[0]]), $this->here)
            ->assertSessionHasErrors('place');

        $this->actingAs($this->user)->post(route('passport.event.collect', [$event, $event->tasks[0]]), ['lat' => 10.2955, 'lng' => 123.9055])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, PassportEventCompletion::count());
    }

    public function test_an_ended_event_cannot_be_done(): void
    {
        $event = $this->hunt(['starts_on' => today()->subDays(10)->toDateString(), 'ends_on' => today()->subDay()->toDateString()]);

        $this->actingAs($this->user)->post(route('passport.event.collect', [$event, $event->tasks[1]]), $this->here)
            ->assertSessionHasErrors('place');
    }

    public function test_announcing_an_event_tells_pilgrims_in_the_bell(): void
    {
        $event = $this->hunt(['announce' => '1']);

        $this->assertSame(1, Notification::where('user_id', $this->user->id)
            ->where('title', __('giya.events.new_title', ['event' => $event->title]))->count());
        $this->assertSame(0, Notification::where('user_id', $this->admin->id)->count());
    }

    public function test_editing_an_event_keeps_progress_on_the_tasks_kept(): void
    {
        $event = $this->hunt();
        [$bell, $hello] = $event->tasks->all();
        $this->actingAs($this->user)->post(route('passport.event.collect', [$event, $hello]), $this->here);

        $this->actingAs($this->admin)->put(route('admin.passport.events.update', $event), [
            'title' => 'Photo scavenger hunt', 'starts_on' => today()->toDateString(), 'ends_on' => today()->addWeek()->toDateString(),
            'is_active' => '1', 'stamps' => 1,
            'tasks' => [['id' => $hello->id, 'title' => 'Say hello to the sacristan', 'needs_photo' => '0'], ['title' => 'The choir loft', 'needs_photo' => '1']],
        ])->assertRedirect();

        $this->assertSame(2, $event->fresh()->tasks()->count());
        $this->assertSame(1, \App\Models\PassportBadge::where('badge', 'e'.$hello->id)->count());
        $this->assertSame(0, \App\Models\PassportEventTask::where('id', $bell->id)->count());
    }

    public function test_the_admin_page_and_profile_list_events(): void
    {
        $event = $this->hunt();

        $this->actingAs($this->admin)->get(route('admin.passport'))->assertOk()->assertSee('Photo scavenger hunt')->assertSee('Running');
        $this->actingAs($this->admin)->get(route('admin.passport', ['view' => 'quests']))->assertOk()->assertSee('Quests for every church');
        $this->actingAs($this->user)->get(route('profile', ['tab' => 'passport']))->assertOk()
            ->assertSee(__('giya.book.kind_event'))->assertSee($event->title);
    }

    public function test_pilgrims_cannot_manage_events(): void
    {
        $this->actingAs($this->user)->get(route('admin.passport'))->assertStatus(403);
    }

    public function test_the_admin_sets_how_many_card_stamps_an_event_gives(): void
    {
        $event = $this->hunt(['stamps' => 3, 'tasks' => [['title' => 'Selfie with the priest', 'needs_photo' => '0']]]);
        $this->assertSame(3, $event->stamps);

        $this->actingAs($this->user)->post(route('passport.event.collect', [$event, $event->tasks[0]]), $this->here)
            ->assertSessionHas('event_done', true);

        $this->assertSame(3, \App\Models\CardStamp::where('source', 'event')->where('source_id', $event->id)->count());
        $this->assertSame(3, \App\Support\StampCard::for($this->user)['total']);
    }
}

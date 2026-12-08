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

    public function test_a_church_stamp_alone_shows_no_window_and_no_bell(): void
    {
        $this->stampTheChurch();
        $this->assertNotNull(ChurchStamp::sole()->seen_at, 'Kept quietly on the church page.');
        $this->actingAs($this->user)->get(route('home'))->assertOk()->assertDontSee('id="earnedModal"', false);
        $this->assertSame(0, Notification::where('user_id', $this->user->id)
            ->where('title', __('giya.book.note_title', ['church' => $this->church->name]))->count());
    }

    public function test_the_earned_window_shows_a_trips_stamps_once_named_after_the_trip(): void
    {
        $type = \App\Models\ItineraryType::firstOrCreate(['name' => 'Custom'], ['is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $trip = \App\Models\Itinerary::create(['user_id' => $this->user->id, 'itinerary_type_id' => $type->id, 'name' => 'Holy Week walk',
            'status' => 'Completed', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([1, 2] as $seq) {
            \App\Models\CardStamp::create(['user_id' => $this->user->id, 'source' => 'trip', 'source_id' => $trip->id, 'seq' => $seq,
                'period' => \App\Support\StampLedger::weekKey(), 'earned_at' => now()]);
        }

        $this->actingAs($this->user)->get(route('home'))->assertOk()
            ->assertSee('id="earnedModal"', false)
            ->assertSee(trans_choice('giya.book.earned_title', 2, ['count' => 2]))
            ->assertSee(trans_choice('giya.book.earned_trip', 2, ['name' => 'Holy Week walk', 'count' => 2]));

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

        // Stamps at once, even with a photo task; the administrator checks after.
        $this->actingAs($this->user)->post(route('passport.event.collect', [$event, $hello]), $this->here)
            ->assertSessionHas('event_done', true)->assertSessionHas('success', __('giya.events.done_toast'));

        $done = PassportEventCompletion::sole();
        $this->assertSame('Approved', $done->status);
        $this->assertNull($done->reviewed_at, 'Waiting in To check.');
        $this->assertSame(1, \App\Models\CardStamp::where('source', 'event')->count());
        $this->assertSame(3, StampReward::where('event_id', $event->id)->value('value'));
        $this->assertSame(6, \App\Models\Itinerary::limitFor($this->user->id), 'Three more free itineraries.');
        $this->assertSame(1, Notification::where('user_id', $this->user->id)
            ->where('title', __('giya.events.note_title', ['event' => $event->title]))->count());

        // The administrator sees it in To check and keeps the stamps.
        $this->actingAs($this->admin)->get(route('admin.passport.events.pilgrims', $event))->assertOk()
            ->assertSee($this->user->email)->assertSee('To check, 1 stamp given')->assertSee('Looks fine');
        $this->actingAs($this->admin)->patch(route('admin.passport.completions.approve', $done))->assertRedirect();
        $this->assertNotNull($done->fresh()->reviewed_at);
        $this->assertSame(1, \App\Models\CardStamp::kept()->where('source', 'event')->count());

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

    public function test_a_rejected_event_comes_back_with_a_note_and_can_be_sent_again(): void
    {
        $event = $this->hunt();
        [$bell, $hello] = $event->tasks->all();
        $this->actingAs($this->user)->post(route('passport.event.collect', [$event, $bell]),
            $this->here + ['photo' => UploadedFile::fake()->image('bell.jpg', 600, 600)]);
        $this->actingAs($this->user)->post(route('passport.event.collect', [$event, $hello]), $this->here);
        $done = PassportEventCompletion::sole();

        $this->assertSame(1, \App\Models\CardStamp::kept()->count(), 'Stamp given at once.');

        // The administrator removes the stamps with a note; redoing a task gives them back.
        $this->actingAs($this->admin)->patch(route('admin.passport.completions.reject', $done), ['note' => 'The bell photo is too dark.'])->assertRedirect();
        $this->assertSame('Rejected', $done->fresh()->status);
        $this->assertSame(0, \App\Models\CardStamp::kept()->count());
        $this->assertSame(1, Notification::where('user_id', $this->user->id)->where('message', 'The bell photo is too dark.')->count());
        $this->actingAs($this->user)->get(route('passport.event', $event))->assertSee('The bell photo is too dark.')->assertSee(__('giya.events.redo'));

        $this->actingAs($this->user)->post(route('passport.event.collect', [$event, $bell]),
            $this->here + ['photo' => UploadedFile::fake()->image('bell2.jpg', 600, 600)]);
        $this->assertSame('Approved', $done->fresh()->status);
        $this->assertSame(1, \App\Models\CardStamp::kept()->count(), 'Stamp back.');
    }

    public function test_the_admin_changes_how_many_stamps_a_pilgrim_keeps(): void
    {
        $event = $this->hunt(['stamps' => 2, 'tasks' => [['title' => 'Selfie with the priest', 'needs_photo' => '1']]]);
        $this->actingAs($this->user)->post(route('passport.event.collect', [$event, $event->tasks[0]]),
            $this->here + ['photo' => UploadedFile::fake()->image('s.jpg', 600, 600)]);
        $done = PassportEventCompletion::sole();
        $this->assertSame(2, \App\Models\CardStamp::kept()->count());

        $this->actingAs($this->admin)->patch(route('admin.passport.completions.stamps', $done), ['stamps' => 1, 'note' => 'Only one photo matches'])->assertRedirect();
        $this->assertSame(1, \App\Models\CardStamp::kept()->count());
        $this->actingAs($this->admin)->patch(route('admin.passport.completions.stamps', $done), ['stamps' => 3])->assertRedirect();
        $this->assertSame(3, \App\Models\CardStamp::kept()->count());
        $this->actingAs($this->admin)->patch(route('admin.passport.completions.stamps', $done), ['stamps' => 0])->assertSessionHasErrors('note');
    }

    public function test_an_event_without_photo_tasks_gives_its_stamps_at_once(): void
    {
        $event = $this->hunt(['tasks' => [['title' => 'Say hello to the sacristan', 'needs_photo' => '0']], 'stamps' => 2]);
        $this->actingAs($this->user)->post(route('passport.event.collect', [$event, $event->tasks[0]]), $this->here)
            ->assertSessionHas('event_done', true);

        $this->assertSame('Approved', PassportEventCompletion::sole()->status);
        $this->assertSame(2, \App\Models\CardStamp::where('source', 'event')->count());
    }

    public function test_a_feast_day_needs_its_town_and_shows_it(): void
    {
        $this->actingAs($this->admin)->post(route('admin.passport.events.store'), [
            'title' => 'Feast of Sta. Catalina', 'kind' => 'feast', 'starts_on' => today()->toDateString(), 'ends_on' => today()->toDateString(),
            'is_active' => '1', 'stamps' => 3, 'tasks' => [['title' => 'Light a candle', 'needs_photo' => '0']],
        ])->assertSessionHasErrors('municipality');

        $event = $this->hunt(['kind' => 'feast', 'municipality' => 'Carcar City', 'title' => 'Feast of Sta. Catalina', 'stamps' => 3]);
        $this->assertTrue($event->isFeast());
        $this->actingAs($this->user)->get(route('passport.event', $event))->assertSee(__('giya.events.feast_of', ['town' => 'Carcar City']));
        $this->actingAs($this->admin)->get(route('admin.passport'))->assertSee('Feast day of Carcar City');
    }

    public function test_an_admin_gives_and_removes_stamps_and_the_pilgrim_sees_why(): void
    {
        $this->actingAs($this->admin)->post(route('admin.passport.stamps.give'),
            ['email' => $this->user->email, 'count' => 2, 'note' => 'Parish Visita on foot'])->assertRedirect();

        $this->assertSame(2, \App\Models\CardStamp::kept()->where('source', 'admin')->count());
        $this->assertSame(2, \App\Support\StampCard::for($this->user)['total']);

        $stamp = \App\Models\CardStamp::where('source', 'admin')->first();
        $this->actingAs($this->admin)->get(route('admin.passport', ['view' => 'stamps']))->assertOk()->assertSee('Parish Visita on foot');
        $this->actingAs($this->admin)->patch(route('admin.passport.stamps.remove', $stamp), ['reason' => 'Given twice by mistake'])->assertRedirect();

        $this->assertSame(1, \App\Models\CardStamp::kept()->count());
        $this->actingAs($this->user)->get(route('profile'))->assertOk()
            ->assertSee(__('giya.book.history'))->assertSee('Parish Visita on foot')
            ->assertSee(__('giya.book.removed', ['reason' => 'Given twice by mistake']));

        $this->actingAs($this->admin)->post(route('admin.passport.stamps.give'), ['email' => 'nobody@example.com', 'count' => 1, 'note' => 'x'])
            ->assertSessionHasErrors('email');
    }

    public function test_a_removed_event_stays_on_record_and_can_be_restored(): void
    {
        $event = $this->hunt(['title' => 'Marian hunt QA']);
        [$bell, $hello] = $event->tasks->all();
        $this->actingAs($this->user)->post(route('passport.event.collect', [$event, $bell]),
            $this->here + ['photo' => UploadedFile::fake()->image('bell.jpg', 600, 600)]);
        $this->actingAs($this->user)->post(route('passport.event.collect', [$event, $hello]), $this->here);
        $this->assertSame(1, PassportEventCompletion::count());

        $this->actingAs($this->admin)->delete(route('admin.passport.events.destroy', $event))
            ->assertRedirect(route('admin.passport', ['events' => 'removed']));

        // Kept, with who removed it; pilgrims no longer see it.
        $this->assertSoftDeleted('passport_events', ['id' => $event->id]);
        $this->assertSame($this->admin->id, PassportEvent::withTrashed()->find($event->id)->deleted_by);
        $this->assertSame(1, PassportEventCompletion::count(), 'Who took part is kept.');
        $this->actingAs($this->user)->get(route('passport.event', $event))->assertNotFound();
        $stamp = \App\Models\CardStamp::where('source', 'event')->sole();
        $this->assertSame($event->title, $stamp->what()['title'], 'The stamp keeps the event name.');
        $this->assertSame(0, \App\Support\PassportEvents::toCheck()->count(), 'Nothing to check on a removed event.');

        // The admin sees it under Removed, and its pilgrims.
        $this->actingAs($this->admin)->get(route('admin.passport'))->assertOk()->assertDontSee('Pilgrims taking part in Marian hunt QA');
        $this->actingAs($this->admin)->get(route('admin.passport', ['events' => 'removed']))->assertOk()
            ->assertSee('Pilgrims taking part in Marian hunt QA')->assertSee('Restore')->assertSee('by Admin');
        $this->actingAs($this->admin)->get(route('admin.passport.events.pilgrims', $event))->assertOk();

        // Restored: back for pilgrims.
        $this->actingAs($this->admin)->patch(route('admin.passport.events.restore', $event))->assertRedirect();
        $this->actingAs($this->user)->get(route('passport.event', $event))->assertOk();
        $this->assertNull($event->fresh()->deleted_by);

        // Delete forever: only once removed, and only by an administrator.
        $this->actingAs($this->admin)->delete(route('admin.passport.events.forever', $event))->assertNotFound();
        $this->actingAs($this->admin)->delete(route('admin.passport.events.destroy', $event));
        $this->actingAs($this->user)->delete(route('admin.passport.events.forever', $event))->assertForbidden();
        $this->actingAs($this->admin)->delete(route('admin.passport.events.forever', $event))->assertRedirect();
        $this->assertNull(PassportEvent::withTrashed()->find($event->id));
        $this->assertSame(1, \App\Models\CardStamp::where('source', 'event')->count(), 'Stamps already earned stay.');
    }

    public function test_finished_events_are_listed_apart(): void
    {
        $event = $this->hunt(['title' => 'Marian hunt QA']);
        $this->travel(10)->days();

        $this->actingAs($this->admin)->get(route('admin.passport'))->assertOk()->assertDontSee('Pilgrims taking part in Marian hunt QA');
        $this->actingAs($this->admin)->get(route('admin.passport', ['events' => 'finished']))->assertOk()
            ->assertSee('Pilgrims taking part in Marian hunt QA')->assertSee('Finished');
        $this->actingAs($this->admin)->get(route('admin.passport', ['events' => 'all']))->assertSee('Pilgrims taking part in Marian hunt QA');
        $this->assertNotNull($event);
    }
}

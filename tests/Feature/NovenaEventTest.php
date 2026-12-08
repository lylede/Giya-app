<?php

namespace Tests\Feature;

use App\Models\CardStamp;
use App\Models\Church;
use App\Models\ChurchCategory;
use App\Models\PassportEvent;
use App\Models\PassportEventCompletion;
use App\Models\User;
use App\Models\VisitHistory;
use App\Support\PassportEvents;
use App\Support\StampCard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * A novena of Masses, like Simbang Gabi: Mass on nine nights (one Mass
 * stamp a night) within the event's dates, every night in a row unless the
 * administrator allows gaps. The last night gives the event's stamps.
 */
class NovenaEventTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $admin;

    private Church $church;

    private Church $other;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-16 18:00:00', 'Asia/Manila'));
        \App\Support\MassTime::forget();
        $this->user = $this->person('pilgrim@example.com', 'devotee');
        $this->admin = $this->person('admin@example.com', 'admin');
        $cat = ChurchCategory::create(['name' => 'Church']);
        $this->church = $this->church('Santo Niño', $cat->id);
        $this->other = $this->church('Cathedral', $cat->id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function person(string $email, string $role): User
    {
        return User::create([
            'name' => ucfirst($role), 'email' => $email, 'password_hash' => bcrypt('secret'),
            'role' => $role, 'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function church(string $name, int $cat): Church
    {
        return Church::create([
            'name' => $name, 'category_id' => $cat, 'location' => 'Cebu',
            'latitude' => 10.29, 'longitude' => 123.9, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function simbangGabi(array $more = []): PassportEvent
    {
        return PassportEvent::create($more + [
            'title' => 'Simbang Gabi', 'kind' => 'novena', 'nights' => 9, 'every_night' => true,
            'starts_on' => '2026-12-16', 'ends_on' => '2026-12-24', 'stamps' => 2, 'is_active' => true,
        ]);
    }

    /** A Mass stamp on this December night, as the Mass check-in gives. */
    private function massOn(int $day, ?Church $church = null): void
    {
        $at = Carbon::parse("2026-12-$day 18:30:00", 'Asia/Manila');
        $church ??= $this->church;
        $visit = VisitHistory::create(['user_id' => $this->user->id, 'church_id' => $church->id,
            'visited_at' => $at, 'completion_status' => 'Completed', 'created_at' => $at, 'updated_at' => $at]);
        CardStamp::create(['user_id' => $this->user->id, 'source' => 'mass', 'source_id' => $visit->id,
            'period' => StampCard::weekOf($at), 'church_id' => $church->id, 'photo_url' => '/x.jpg', 'earned_at' => $at]);
    }

    private function on(int $day): void
    {
        Carbon::setTestNow(Carbon::parse("2026-12-$day 19:30:00", 'Asia/Manila'));
    }

    public function test_nine_nights_in_a_row_light_the_parols_and_finish_it(): void
    {
        $event = $this->simbangGabi();

        foreach (range(16, 23) as $d) {
            $this->on($d);
            $this->massOn($d);
            PassportEvents::massCollected($this->user);
        }
        $p = PassportEvents::progress($this->user, $event);
        $this->assertSame(8, $p['got']);
        $this->assertNull($p['finished']);

        $this->on(24);
        $this->massOn(24);
        $done = PassportEvents::massCollected($this->user)->first();
        $this->assertTrue($done['just_done'] ?? false);
        $this->assertSame('Approved', PassportEventCompletion::first()->status);
        $this->assertSame(2, CardStamp::kept()->where('source', 'event')->where('source_id', $event->id)->count(), 'The event\'s 2 stamps.');

        // Only once.
        PassportEvents::massCollected($this->user);
        $this->assertSame(1, PassportEventCompletion::count());

        $this->actingAs($this->user)->get(route('passport.event', $event))
            ->assertOk()->assertSee('nv-parols', false)->assertSee(__('giya.events.finished'));
    }

    public function test_a_missed_night_starts_it_again_and_then_it_cannot_finish(): void
    {
        $event = $this->simbangGabi();
        foreach ([16, 17, 18] as $d) {
            $this->massOn($d);
        }

        $this->on(18);
        $this->assertSame(3, PassportEvents::nights($this->user, $event)['got']);

        // Missed the 19th: on the 20th the run is broken, and 5 nights are left of 9.
        $this->on(20);
        $n = PassportEvents::nights($this->user, $event);
        $this->assertSame(0, $n['got']);
        $this->assertTrue($n['broken']);
        $this->assertTrue($n['out'], 'Nights 20 to 24 are only 5.');

        $this->actingAs($this->user)->get(route('passport.event', $event))->assertSee(__('giya.novena.out'));
    }

    public function test_any_nights_count_when_the_admin_allows_gaps(): void
    {
        $event = $this->simbangGabi(['every_night' => false, 'nights' => 5]);
        foreach ([16, 18, 20, 22] as $d) {
            $this->massOn($d);
        }
        $this->on(23);
        $this->massOn(23);

        PassportEvents::massCollected($this->user);
        $this->assertSame(1, PassportEventCompletion::where('event_id', $event->id)->count());
    }

    public function test_only_the_event_church_counts_when_it_has_one(): void
    {
        $event = $this->simbangGabi(['church_id' => $this->church->id, 'every_night' => false, 'nights' => 2]);
        $this->massOn(16, $this->other);
        $this->massOn(17, $this->other);
        $this->on(17);
        $this->assertSame(0, PassportEvents::nights($this->user, $event)['got']);

        $this->massOn(17);
        $this->assertSame(1, PassportEvents::nights($this->user, $event)['got']);
    }

    public function test_revoked_mass_stamps_and_masses_outside_the_dates_do_not_count(): void
    {
        $event = $this->simbangGabi(['every_night' => false]);
        $this->massOn(15);
        $this->massOn(16);
        CardStamp::where('earned_at', '>=', '2026-12-16')->update(['revoked_at' => now()]);
        $this->on(16);

        $this->assertSame(0, PassportEvents::nights($this->user, $event)['got']);
    }

    public function test_collecting_the_mass_stamp_lights_tonight(): void
    {
        $event = $this->simbangGabi();
        $this->actingAs($this->user)->post(route('mass.store'),
            ['lat' => 10.29, 'lng' => 123.9, 'photo' => \Illuminate\Http\UploadedFile::fake()->image('mass.jpg', 800, 600)])
            ->assertSessionHasNoErrors();
        $this->travel(\App\Support\MassTime::NO_TIMES_WAIT + 1)->minutes();
        $this->actingAs($this->user)->post(route('mass.collect'), ['lat' => 10.29, 'lng' => 123.9])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($m) => str_contains($m, __('giya.novena.night_of', ['night' => 1, 'need' => 9, 'event' => 'Simbang Gabi'])));

        $this->assertSame(1, PassportEvents::nights($this->user, $event)['got']);
    }

    public function test_admin_makes_a_simbang_gabi_with_no_tasks(): void
    {
        $this->actingAs($this->admin)->get(route('admin.passport'))
            ->assertOk()->assertSee('data-preset="simbang"', false)->assertSee('Novena of Masses (Simbang Gabi)');

        $this->actingAs($this->admin)->post(route('admin.passport.events.store'), [
            'title' => 'Simbang Gabi', 'kind' => 'novena', 'nights' => 9, 'every_night' => 1,
            'starts_on' => '2026-12-16', 'ends_on' => '2026-12-24', 'stamps' => 2, 'is_active' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.passport'));

        $event = PassportEvent::firstOrFail();
        $this->assertTrue($event->isNovena());
        $this->assertSame(9, $event->nightsNeeded());
        $this->assertTrue($event->every_night);
        $this->assertSame(0, $event->tasks()->count());

        $this->actingAs($this->admin)->get(route('admin.passport'))->assertSee('9 nights of Mass');

        // Gaps allowed when the box is left unticked.
        $this->actingAs($this->admin)->put(route('admin.passport.events.update', $event), [
            'title' => 'Simbang Gabi', 'kind' => 'novena', 'nights' => 7,
            'starts_on' => '2026-12-16', 'ends_on' => '2026-12-24', 'stamps' => 2, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertFalse($event->fresh()->every_night);
        $this->assertSame(7, $event->fresh()->nights);
    }

    public function test_a_novena_cannot_need_more_nights_than_its_dates(): void
    {
        $this->actingAs($this->admin)->post(route('admin.passport.events.store'), [
            'title' => 'Short novena', 'kind' => 'novena', 'nights' => 9,
            'starts_on' => '2026-12-20', 'ends_on' => '2026-12-24', 'stamps' => 1, 'is_active' => 1,
        ])->assertSessionHasErrors('nights');

        // Other events still need a task.
        $this->actingAs($this->admin)->post(route('admin.passport.events.store'), [
            'title' => 'Hunt', 'kind' => 'event', 'starts_on' => '2026-12-20', 'ends_on' => '2026-12-24', 'stamps' => 1,
        ])->assertSessionHasErrors('tasks');
        $this->assertSame(0, PassportEvent::count());
    }

    public function test_admin_sees_each_pilgrims_parols(): void
    {
        $event = $this->simbangGabi();
        foreach ([16, 17, 18] as $d) {
            $this->massOn($d);
        }
        $this->on(18);

        $this->actingAs($this->admin)->get(route('admin.passport.events.pilgrims', $event))
            ->assertOk()->assertSee('3 of 9 nights')->assertSee('nv-parols is-small', false);
    }
}

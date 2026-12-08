<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\ChurchBadge;
use App\Models\ChurchCategory;
use App\Models\ChurchHighlight;
use App\Models\ChurchStamp;
use App\Models\PassportBadge;
use App\Models\User;
use App\Models\VisitHistory;
use App\Support\PassportBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * The Pilgrim Passport as church pages: badges collected at the church, and
 * the church stamp once every required one is in.
 */
class PassportPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Church $church;

    /** At the church door. */
    private array $here = ['lat' => 10.2945, 'lng' => 123.9021];

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->person('pilgrim@example.com', 'devotee');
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

    private function collect(string $badge, array $extra = [], ?array $where = null)
    {
        return $this->actingAs($this->user)
            ->post(route('passport.collect', [$this->church, $badge]), ($where ?? $this->here) + $extra);
    }

    public function test_every_church_has_the_standard_badges_plus_its_own(): void
    {
        ChurchHighlight::create(['church_id' => $this->church->id, 'title' => 'The Santo Niño', 'sort_order' => 0]);
        ChurchBadge::create(['church_id' => $this->church->id, 'title' => 'Photo with the Santo Niño', 'needs_photo' => true, 'is_required' => true]);

        $keys = collect(PassportBook::badgesFor($this->church))->pluck('key')->all();

        $this->assertSame(['pray', 'candle', 'highlight', 'photo'], array_slice($keys, 0, 4));
        $this->assertCount(5, $keys);
    }

    public function test_a_badge_is_collected_only_at_the_church(): void
    {
        // Two kilometres away, not checked in.
        $this->collect('pray', [], ['lat' => 10.31, 'lng' => 123.89])->assertSessionHasErrors('place');
        $this->assertSame(0, PassportBadge::count());

        $this->collect('pray')->assertRedirect(route('passport.page', $this->church));
        $this->assertSame(1, PassportBadge::count());
    }

    public function test_a_check_in_earlier_today_is_not_being_there_now(): void
    {
        VisitHistory::create(['user_id' => $this->user->id, 'church_id' => $this->church->id, 'visited_at' => now(),
            'completion_status' => 'Completed', 'created_at' => now(), 'updated_at' => now()]);

        // Only the phone's own position counts: one visit does not open the church all day.
        $this->collect('candle', ['note' => 'For Lola'], [])->assertSessionHasErrors();
        $this->assertSame(0, PassportBadge::count());

        // With "be at the church" off (a demo), it is trusted.
        \App\Support\Presence::set(false);
        $this->collect('candle', ['note' => 'For Lola'], [])->assertSessionHasNoErrors();
        $this->assertSame('For Lola', PassportBadge::where('badge', 'candle')->value('note'));
    }

    public function test_the_stamp_comes_with_the_last_required_badge_over_several_visits(): void
    {
        $optional = ChurchBadge::create(['church_id' => $this->church->id, 'title' => 'Ring the bell', 'needs_photo' => false, 'is_required' => false]);

        $this->collect('pray');
        $this->travel(3)->days();
        $this->collect('candle');
        $this->assertSame(0, ChurchStamp::count(), 'Not yet: the photo is still to come.');

        $this->collect('photo', ['photo' => UploadedFile::fake()->image('me.jpg', 800, 600)])
            ->assertSessionHas('just_stamped', true);

        $this->assertSame(1, ChurchStamp::count());
        // Kept quietly: card stamps come from whole trips, so no bell for one church.
        $this->assertSame(0, \App\Models\Notification::where('user_id', $this->user->id)
            ->where('title', __('giya.book.note_title', ['church' => $this->church->name]))->count());

        // The optional one was never needed, and the stamp is given once.
        $this->collect($optional->key());
        $this->assertSame(1, ChurchStamp::count());
    }

    public function test_a_custom_photo_badge_needs_a_photo(): void
    {
        $b = ChurchBadge::create(['church_id' => $this->church->id, 'title' => 'Photo with the Santo Niño', 'needs_photo' => true, 'is_required' => true]);

        $this->collect($b->key())->assertSessionHasErrors('photo');
        $this->collect($b->key(), ['photo' => UploadedFile::fake()->image('nino.jpg', 600, 600)])->assertSessionHasNoErrors();
        $this->assertNotNull(PassportBadge::where('badge', $b->key())->value('photo_url'));
    }

    public function test_the_page_and_the_profile_show_progress_and_the_stamp(): void
    {
        $this->collect('pray');

        $this->actingAs($this->user)->get(route('passport.page', $this->church))->assertOk()
            ->assertSee(__('giya.book.got_of', ['got' => 1, 'need' => 3]))
            ->assertSee(__('giya.book.seal_pending_aria', ['church' => $this->church->name]))
            // Back goes to the church's information page, where it was opened from.
            ->assertSee('href="'.route('churches.show', $this->church).'"', false)
            ->assertSee(__('giya.book.back_church'));

        $this->collect('candle');
        $this->collect('photo', ['photo' => UploadedFile::fake()->image('me.jpg', 600, 600)]);

        // Church pages are not stamps on the profile: stamps come from
        // itineraries, events and Mass, so this list is still empty.
        $this->actingAs($this->user)->get(route('profile', ['tab' => 'passport']))->assertOk()
            ->assertSee(__('giya.book.my_stamps'))
            ->assertDontSee('pb-card is-approved', false);

        // The church's information page no longer links to it.
        $this->actingAs($this->user)->get(route('churches.show', $this->church))->assertOk()
            ->assertDontSee('church-passport-link', false);
    }

    public function test_admin_adds_edits_and_removes_a_church_badge(): void
    {
        $admin = $this->person('admin@example.com', 'admin');

        $this->actingAs($admin)->post(route('admin.badges.store', $this->church), [
            'title' => 'Photo with the Santo Niño', 'needs_photo' => '1', 'is_required' => '1',
        ])->assertRedirect();
        $badge = ChurchBadge::sole();
        $this->assertTrue($badge->is_required);

        $panel = $this->actingAs($admin)->getJson(route('admin.destinations.panel', $this->church))->json('passport');
        $this->assertSame('Photo with the Santo Niño', $panel['items'][0]['title']);

        $this->actingAs($admin)->patch(route('admin.badges.update', $badge), ['title' => 'Kiss the Santo Niño glass'])->assertRedirect();
        $this->assertFalse($badge->fresh()->is_required, 'Unticked means optional.');

        $this->actingAs($admin)->delete(route('admin.badges.destroy', $badge))->assertRedirect();
        $this->assertSame(0, ChurchBadge::count());
    }

    public function test_a_pilgrim_cannot_add_badges(): void
    {
        $this->actingAs($this->user)->post(route('admin.badges.store', $this->church), ['title' => 'Mine'])->assertStatus(403);
    }
}

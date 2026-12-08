<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\ChurchCategory;
use App\Models\Itinerary;
use App\Models\Notification;
use App\Models\SiteSetting;
use App\Models\StampReward;
use App\Models\SubscriptionPlan;
use App\Models\Transaction;
use App\Models\User;
use App\Models\VisitHistory;
use App\Support\StampCard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The pilgrim stamp card: a stamp for each week with a church visit, seven
 * to a card, and the reward the admin chose for a full card.
 */
class StampCardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Church $church;

    protected function setUp(): void
    {
        parent::setUp();
        // A Sunday morning: every "weeks ago" below is a Sunday too.
        Carbon::setTestNow(Carbon::parse('2026-12-13 10:00:00', 'Asia/Manila'));
        \App\Support\MassTime::forget();

        $this->user = $this->person('pilgrim@example.com', 'devotee');
        $cat = ChurchCategory::create(['name' => 'Church']);
        $this->church = Church::create([
            'name' => 'Santo Niño', 'category_id' => $cat->id, 'location' => 'Cebu',
            'latitude' => 10.29, 'longitude' => 123.9, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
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

    /** A Sunday Mass stamp this many weeks ago (0 is this Sunday), as the Mass check-in gives. */
    private function visitWeeksAgo(int ...$weeks): void
    {
        foreach (array_unique($weeks) as $w) {
            $at = now()->subWeeks($w);
            $visit = VisitHistory::create([
                'user_id' => $this->user->id, 'church_id' => $this->church->id,
                'visited_at' => $at, 'completion_status' => 'Completed',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            \App\Models\CardStamp::create(['user_id' => $this->user->id, 'source' => 'mass', 'source_id' => $visit->id,
                'period' => StampCard::weekOf($at), 'church_id' => $this->church->id, 'photo_url' => '/x.jpg', 'earned_at' => $at]);
        }
    }

    private function massCheckIn(array $where = ['lat' => 10.29, 'lng' => 123.9])
    {
        return $this->actingAs($this->user)->post(route('mass.store'),
            $where + ['photo' => \Illuminate\Http\UploadedFile::fake()->image('mass.jpg', 800, 600)]);
    }

    /** Step 2: collect at the church after Mass. */
    private function massCollect(array $where = ['lat' => 10.29, 'lng' => 123.9])
    {
        return $this->actingAs($this->user)->post(route('mass.collect'), $where);
    }

    /** Both steps at a church with no Mass times: check in, an hour later collect. */
    private function massStamp(): void
    {
        $this->massCheckIn()->assertSessionHasNoErrors();
        $this->travel(\App\Support\MassTime::NO_TIMES_WAIT + 1)->minutes();
        $this->massCollect()->assertSessionHasNoErrors();
    }

    public function test_one_mass_stamp_a_day_with_a_photo(): void
    {
        // Step 1: check in. No stamp yet: Mass is not over.
        $this->massCheckIn()->assertRedirect(route('mass.show'))->assertSessionHasNoErrors();
        $this->assertSame(0, \App\Models\CardStamp::count());
        $this->actingAs($this->user)->get(route('mass.show'))->assertOk()->assertSee(__('giya.mass.waiting_title'));
        $this->assertSame(__('giya.mass.wait_note_title'), \App\Models\Notification::where('user_id', $this->user->id)->value('title'));
        $this->massCollect()->assertSessionHasErrors('mass');

        // Step 2: after Mass, at the church.
        $this->travel(\App\Support\MassTime::NO_TIMES_WAIT + 1)->minutes();
        $this->actingAs($this->user)->get(route('mass.show'))->assertSee(__('giya.mass.collect_btn'));
        $this->assertSame(1, \App\Support\Notifier::massCollect(), 'The phone is told to collect.');
        $this->massCollect(['lat' => 10.45, 'lng' => 123.75])->assertSessionHasErrors('mass');   // left already
        $this->massCollect()->assertRedirect(route('profile'))->assertSessionHasNoErrors();

        $this->massCheckIn()->assertSessionHasErrors('mass');   // one a day

        $card = StampCard::for($this->user);
        $this->assertSame(1, $card['total']);
        $this->assertTrue($card['stamped_now']);
        $this->assertSame('mass', $card['stamps'][0]->source);
    }

    public function test_mass_check_in_needs_a_photo_and_a_church(): void
    {
        $this->actingAs($this->user)->post(route('mass.store'), ['lat' => 10.29, 'lng' => 123.9])->assertSessionHasErrors('photo');
        $this->massCheckIn(['lat' => 10.40, 'lng' => 123.70])->assertSessionHasErrors('mass');
        $this->assertSame(0, \App\Models\CardStamp::count());
    }

    public function test_any_day_mass_counts_once_a_day(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 05:52:00', 'Asia/Manila'));   // a Wednesday, 8 minutes before Mass
        $daily = \App\Models\Schedule::create(['church_id' => $this->church->id, 'event_name' => 'Morning Mass', 'event_type' => 'Mass',
            'start_time' => '06:00:00', 'end_time' => '07:00:00', 'status' => 'Published',
            'recurrence' => 'Daily', 'recurrence_rule' => ['type' => 'daily']]);
        \App\Support\MassTime::forget();

        $this->massCheckIn()->assertSessionHasNoErrors();
        Carbon::setTestNow(Carbon::parse('2026-12-16 06:59:00', 'Asia/Manila'));
        $this->massCollect()->assertSessionHasErrors('mass');                       // a minute before the end
        Carbon::setTestNow(Carbon::parse('2026-12-16 07:05:00', 'Asia/Manila'));
        $this->massCollect()->assertSessionHasNoErrors();
        $this->massCheckIn()->assertSessionHasErrors('mass');                       // one a day

        // Thursday: too early, too late, then in time.
        foreach (['05:45:00', '06:20:00', '12:00:00'] as $t) {
            Carbon::setTestNow(Carbon::parse('2026-12-17 '.$t, 'Asia/Manila'));
            \App\Support\MassTime::forget();
            $this->massCheckIn()->assertSessionHasErrors('mass');
        }
        Carbon::setTestNow(Carbon::parse('2026-12-17 06:14:00', 'Asia/Manila'));    // late, but within 15 minutes
        $this->massCheckIn()->assertSessionHasNoErrors();
        Carbon::setTestNow(Carbon::parse('2026-12-17 08:01:00', 'Asia/Manila'));    // over an hour after the end: missed
        $this->massCollect()->assertSessionHasErrors('mass');
        Carbon::setTestNow(Carbon::parse('2026-12-17 06:14:00', 'Asia/Manila'));
        \App\Models\MassCheckIn::query()->delete();
        $this->massCheckIn()->assertSessionHasNoErrors();
        Carbon::setTestNow(Carbon::parse('2026-12-17 07:30:00', 'Asia/Manila'));
        $this->massCollect()->assertSessionHasNoErrors();

        $this->assertSame(2, \App\Models\CardStamp::where('source', 'mass')->count());
        $this->assertSame(1, count(\App\Support\StampCard::weeks($this->user->id)), 'Both in the same week: one week for the streak.');
        $this->assertNotNull($daily);
    }

    public function test_a_visit_alone_is_not_a_stamp(): void
    {
        VisitHistory::create(['user_id' => $this->user->id, 'church_id' => $this->church->id,
            'visited_at' => now(), 'completion_status' => 'Completed', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(0, StampCard::for($this->user)['total']);
    }

    public function test_an_admin_can_remove_a_fake_mass_stamp(): void
    {
        $this->massStamp();
        $stamp = \App\Models\CardStamp::sole();
        $admin = $this->person('admin@example.com', 'admin');

        $this->actingAs($admin)->get(route('admin.passport', ['view' => 'mass']))->assertOk()->assertSee('Remove stamp');
        $this->actingAs($admin)->patch(route('admin.passport.mass.revoke', $stamp), ['reason' => 'A screenshot, not a photo from Mass'])->assertRedirect();

        $this->assertSame(0, StampCard::for($this->user)['total']);
        $this->assertSame(1, \App\Models\Notification::where('user_id', $this->user->id)->where('title', __('giya.ledger.revoked_title'))->count());
    }

    public function test_streaks_count_weeks_in_a_row(): void
    {
        $this->visitWeeksAgo(1, 2, 3, 6, 7, 8, 9, 10);

        $card = StampCard::for($this->user);

        // Last week counts as current: this week is not over yet.
        $this->assertSame(3, $card['streak']);
        $this->assertSame(5, $card['best']);
    }

    public function test_a_gap_of_a_whole_week_ends_the_streak(): void
    {
        $this->visitWeeksAgo(2, 3, 4);

        $this->assertSame(0, StampCard::for($this->user)['streak']);
        $this->assertSame(3, StampCard::for($this->user)['best']);
    }

    public function test_a_full_card_gives_an_extra_itinerary_once(): void
    {
        $this->visitWeeksAgo(0, 1, 2, 3, 4, 5, 6);
        \App\Models\StampReward::query()->delete();

        $this->assertSame(3, Itinerary::limitFor($this->user->id));

        $given = StampCard::grant($this->user);
        StampCard::grant($this->user);

        $this->assertCount(1, $given);
        $this->assertSame(1, StampReward::count());
        $this->assertSame(4, Itinerary::limitFor($this->user->id), 'The default reward is one more free itinerary.');
        $this->assertSame(1, Notification::where('user_id', $this->user->id)
            ->where('title', __('giya.stamps.note_title', ['n' => 1]))->count());

        // The full card stays on show for the rest of the week, with its reward.
        $card = StampCard::for($this->user);
        $this->assertSame(7, $card['filled']);
        $this->assertSame(1, $card['card']);
        $this->assertNotNull($card['given']);
    }

    public function test_the_admin_can_make_it_a_week_of_premium(): void
    {
        SiteSetting::write(['stamp_reward_type' => 'premium_week', 'stamp_reward_value' => '7']);
        $this->visitWeeksAgo(0, 1, 2, 3, 4, 5, 6);

        $this->assertFalse($this->user->fresh()->is_premium);
        StampCard::grant($this->user);

        $this->assertTrue($this->user->fresh()->is_premium);
        $until = Transaction::premiumExpiryByUser([$this->user->id])[$this->user->id];
        $this->assertSame(now()->addDays(7)->toDateString(), $until->toDateString());
    }

    public function test_a_discount_is_shown_and_spent_by_the_payment_it_went_to(): void
    {
        SiteSetting::write(['stamp_reward_type' => 'discount', 'stamp_reward_value' => '20']);
        $this->visitWeeksAgo(0, 1, 2, 3, 4, 5, 6);
        StampCard::grant($this->user);

        $plan = SubscriptionPlan::create(['name' => 'Monthly', 'price' => 100, 'currency' => 'PHP',
            'duration_days' => 30, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->user)->get(route('upgrade'))->assertOk()
            ->assertSee(__('giya.stamps.discount_title', ['pct' => 20]))
            ->assertSee('₱80', false);

        $t = Transaction::create(['user_id' => $this->user->id, 'plan_type_id' => $plan->id, 'amount' => 80,
            'currency' => 'PHP', 'status' => 'Pending', 'reference_no' => 'GIYA-T1', 'created_at' => now(), 'updated_at' => now()]);
        StampReward::first()->update(['transaction_id' => $t->id]);

        $t->settle('Paid');

        $this->assertNotNull(StampReward::first()->used_at);
        $this->assertNull(StampReward::openDiscount($this->user->id));
    }

    public function test_a_failed_payment_keeps_the_discount(): void
    {
        SiteSetting::write(['stamp_reward_type' => 'discount', 'stamp_reward_value' => '20']);
        $this->visitWeeksAgo(0, 1, 2, 3, 4, 5, 6);
        StampCard::grant($this->user);

        $plan = SubscriptionPlan::create(['name' => 'Monthly', 'price' => 100, 'currency' => 'PHP',
            'duration_days' => 30, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $t = Transaction::create(['user_id' => $this->user->id, 'plan_type_id' => $plan->id, 'amount' => 80,
            'currency' => 'PHP', 'status' => 'Pending', 'reference_no' => 'GIYA-T2', 'created_at' => now(), 'updated_at' => now()]);
        StampReward::first()->update(['transaction_id' => $t->id]);

        $t->settle('Failed');

        $this->assertNotNull(StampReward::openDiscount($this->user->id));
    }

    public function test_changing_the_reward_does_not_change_cards_already_given(): void
    {
        $this->visitWeeksAgo(0, 1, 2, 3, 4, 5, 6);
        StampCard::grant($this->user);

        SiteSetting::write(['stamp_reward_type' => 'discount', 'stamp_reward_value' => '30']);

        $this->assertSame('itinerary', StampReward::first()->type);
    }

    public function test_profile_shows_the_card_and_the_streak_achievements(): void
    {
        $this->visitWeeksAgo(0, 1, 2, 3);

        $html = $this->actingAs($this->user)->get(route('profile'))->assertOk()->getContent();

        $this->assertStringContainsString(__('giya.stamps.title'), $html);
        $this->assertSame(4, substr_count($html, 'stampcard-slot is-stamped'));
        $this->assertStringContainsString(e(StampCard::rewardLabel()), $html, 'The seventh circle names the reward.');
        $this->assertStringContainsString(e(__('giya.badge.sundays_4_t')), $html);
        $this->assertStringContainsString(e(trans_choice('giya.stamps.streak', 4, ['count' => 4])), $html);
        $this->assertStringContainsString(e(__('giya.passport.progress', ['have' => 4, 'goal' => 8])), $html, 'A locked streak badge shows how far along it is.');
    }

    public function test_admin_sets_a_reward_for_each_card(): void
    {
        $admin = $this->person('admin@example.com', 'admin');

        $this->actingAs($admin)->get(route('admin.transactions', ['view' => 'stamps']))
            ->assertOk()->assertSee('Stamp card rewards')->assertSee('Card 4 and after')
            ->assertSee('Pilgrim Certificate (printable)')->assertSee('Gold profile frame and title');

        // By default: Card 2 a certificate, Card 3 a gold frame.
        $this->assertSame('certificate', StampCard::reward(2)[0]);
        $this->assertSame(['frame', 1, 'Faithful Pilgrim'], StampCard::reward(3));

        $this->actingAs($admin)->patch(route('admin.stamps.reward'), ['levels' => [
            ['type' => 'discount', 'value' => 25],
            ['type' => 'certificate'],
            ['type' => 'frame', 'title' => 'Pilgrim of Cebu'],
            ['type' => 'premium_month'],
        ]])->assertRedirect(route('admin.transactions', ['view' => 'stamps']));

        $this->assertSame(['discount', 25, null], StampCard::reward(1));
        $this->assertSame(['frame', 1, 'Pilgrim of Cebu'], StampCard::reward(3));
        $this->assertSame(['premium_month', 30, null], StampCard::reward(4));
        $this->assertSame(['premium_month', 30, null], StampCard::reward(9), 'Card 4 and after.');
    }

    public function test_full_cards_give_a_certificate_and_a_gold_title(): void
    {
        $this->visitWeeksAgo(...range(0, 20));   // 21 stamps: three full cards
        StampCard::grant($this->user);
        $rewards = StampReward::where('user_id', $this->user->id)->orderBy('card_number')->get();
        $this->assertSame(['itinerary', 'certificate', 'frame'], $rewards->pluck('type')->all());

        $cert = $rewards[1];
        $this->actingAs($this->user)->get(route('rewards.certificate', $cert))->assertOk()
            ->assertSee($this->user->name)->assertSee('Certificate of Pilgrimage')->assertSee($cert->certificateNo());
        $other = $this->person('other@example.com', 'devotee');
        $this->actingAs($other)->get(route('rewards.certificate', $cert))->assertNotFound();

        $this->actingAs($this->user)->get(route('profile'))->assertOk()
            ->assertSee('gold-frame is-gold', false)->assertSee('gold-frame-art', false)->assertSee('Faithful Pilgrim')
            ->assertSee(__('giya.book.rewards'))->assertSee(route('rewards.certificate', $cert), false);
    }

    public function test_admin_edits_the_certificate_template(): void
    {
        $admin = $this->person('admin@example.com', 'admin');
        $this->actingAs($admin)->get(route('admin.certificate'))->assertOk()->assertSee('Certificate template');
        $this->actingAs($admin)->get(route('admin.certificate.preview'))->assertOk()->assertSee('Juan dela Cruz');

        $this->actingAs($admin)->patch(route('admin.certificate.save'), [
            'heading' => 'Certificate of Faith', 'intro' => 'Awarded to', 'body' => ':name filled card :card.',
            'verse' => '', 'verse_ref' => '', 'signer' => 'Fr. Pedro', 'signer_role' => 'Parish priest',
        ])->assertRedirect(route('admin.certificate'));

        $this->actingAs($admin)->get(route('admin.certificate.preview'))
            ->assertSee('Certificate of Faith')->assertSee('Juan dela Cruz filled card 2.')->assertSee('Fr. Pedro');
        $this->actingAs($this->user)->get(route('admin.certificate'))->assertStatus(403);
    }

    public function test_a_pilgrim_cannot_change_the_reward(): void
    {
        $this->actingAs($this->user)->patch(route('admin.stamps.reward'), ['levels' => array_fill(0, 4, ['type' => 'premium_month'])])
            ->assertStatus(403);
    }

    public function test_the_card_shows_a_gospel_line(): void
    {
        $this->visitWeeksAgo(0);
        $verse = StampCard::for($this->user)['verse'];

        $this->actingAs($this->user)->get(route('profile'))->assertOk()
            ->assertSee(e($verse[0]), false);
    }

    /** My stamps is its own tab, with its own address; the stamp card stays on Overview. */
    public function test_my_stamps_has_its_own_tab_and_address(): void
    {
        $this->actingAs($this->user)->get(route('profile.stamps'))->assertRedirect(route('profile', ['tab' => 'stamps']));

        foreach (['stamps', 'passport'] as $tab) {
            $html = $this->actingAs($this->user)->get(route('profile', ['tab' => $tab]))->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/class="profile-tab is-active"\s+data-tab="stamps"/', $html);
            $this->assertMatchesRegularExpression('/class="profile-panel\s*" id="panel-stamps"/', $html);
            $this->assertStringContainsString(__('giya.book.history'), $html);
        }

        // The 7-stamp card is on Overview, not in My stamps.
        $html = $this->actingAs($this->user)->get(route('profile'))->getContent();
        $overview = substr($html, strpos($html, 'id="panel-overview"'));
        $this->assertStringContainsString('id="stampCardTitle"', $overview);
        $this->assertStringNotContainsString('id="stampCardTitle"', substr($html, strpos($html, 'id="panel-stamps"'), strpos($html, 'id="panel-overview"') - strpos($html, 'id="panel-stamps"')));
    }

    private function sundayMass(string $start = '06:00:00', string $end = '07:00:00'): \App\Models\Schedule
    {
        $s = \App\Models\Schedule::create(['church_id' => $this->church->id, 'event_name' => 'Sunday Mass', 'event_type' => 'Mass',
            'start_time' => $start, 'end_time' => $end, 'status' => 'Published', 'is_recurring' => true,
            'recurrence' => 'Weekly (Sunday)', 'recurrence_rule' => ['type' => 'weekly', 'days' => [0]],
            'created_at' => now(), 'updated_at' => now()]);
        \App\Support\MassTime::forget();

        return $s;
    }

    public function test_remind_me_notifies_an_hour_before_mass_every_week(): void
    {
        $mass = $this->sundayMass('18:00:00', '19:00:00');

        $this->actingAs($this->user)->postJson(route('mass.remind', $mass), ['weekday' => 0])->assertOk()->assertJsonPath('on', true);

        // 10 AM: too early. 5:10 PM: within the hour.
        $this->assertSame(0, \App\Support\MassReminders::deliverAll());
        Carbon::setTestNow(Carbon::parse('2026-12-13 17:10:00', 'Asia/Manila'));
        $this->assertSame(1, \App\Support\MassReminders::deliverAll());
        $this->assertSame(0, \App\Support\MassReminders::deliverAll(), 'Once per Mass.');

        $note = \App\Models\Notification::where('user_id', $this->user->id)->sole();
        $this->assertSame(__('giya.massrem.title', ['time' => '6:00 PM']), $note->title);

        // Next Sunday, again.
        Carbon::setTestNow(Carbon::parse('2026-12-20 17:30:00', 'Asia/Manila'));
        $this->assertSame(1, \App\Support\MassReminders::deliverAll());

        // Tap again: off.
        $this->actingAs($this->user)->postJson(route('mass.remind', $mass), ['weekday' => 0])->assertJsonPath('on', false);
        $this->assertSame(0, \App\Models\MassReminder::count());
    }

    public function test_the_schedule_tab_lists_this_weeks_masses_with_check_in_during_mass(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-13 09:22:00', 'Asia/Manila'));   // 8 minutes before Mass
        $mass = $this->sundayMass('09:30:00', '10:30:00');
        $this->church->load('schedules');

        $this->actingAs($this->user)->get(route('churches.show', $this->church))->assertOk()
            ->assertSee(__('giya.massrem.week'))
            ->assertSee(route('mass.show', ['church' => $this->church->id]), false)
            ->assertSee(route('mass.remind', $mass), false);

        $this->massCheckIn(['lat' => 10.29, 'lng' => 123.9, 'church_id' => $this->church->id])->assertSessionHasNoErrors();
        $this->actingAs($this->user)->get(route('churches.show', $this->church))->assertSee('mass-mine', false);
        Carbon::setTestNow(Carbon::parse('2026-12-13 10:31:00', 'Asia/Manila'));
        $this->massCollect()->assertSessionHasNoErrors();
        $this->assertSame($mass->id, \App\Models\CardStamp::sole()->schedule_id, 'The admin sees which Mass it was.');
    }

    public function test_no_check_in_outside_a_mass_time(): void
    {
        $this->sundayMass('06:00:00', '07:00:00');   // it is 10 AM: over

        $this->massCheckIn(['lat' => 10.29, 'lng' => 123.9, 'church_id' => $this->church->id])->assertSessionHasErrors('mass');
    }

    public function test_admin_marks_a_mass_photo_fine_and_it_leaves_the_waiting_list(): void
    {
        $this->massStamp();
        $admin = $this->person('admin@example.com', 'admin');

        $this->actingAs($admin)->patch(route('admin.passport.mass.review', \App\Models\CardStamp::sole()))->assertRedirect();
        $this->actingAs($admin)->get(route('admin.passport', ['view' => 'mass']))->assertSee('Nothing to look at');
        $this->assertSame(1, StampCard::for($this->user)['total'], 'The stamp stays.');
    }

    public function test_my_parish_is_gone(): void
    {
        $this->actingAs($this->user)->get(route('profile'))->assertDontSee(__('giya.parish.title'));
    }

    /** Only six achievements show; the rest wait behind Show more. */
    public function test_only_six_achievements_show_before_show_more(): void
    {
        $html = $this->actingAs($this->user)->get(route('profile'))->assertOk()->getContent();
        $list = substr($html, strpos($html, 'id="achList"'));
        $list = substr($list, 0, strpos($list, '</ul>'));

        $all = substr_count($list, '<li class="pp-badge');
        $this->assertGreaterThan(6, $all);
        $this->assertSame(6, $all - substr_count($list, 'is-extra'));
        $this->assertStringContainsString(__('giya.ach.show_all', ['n' => $all - 6]), $html);
    }

    public function test_frames_come_in_silver_gold_and_jubilee(): void
    {
        $this->assertNull(\App\Support\PilgrimFrame::for($this->user));

        // Two full cards: silver, on the profile and in the top bar.
        $this->visitWeeksAgo(...range(0, 13));
        \App\Support\PilgrimFrame::forget();
        $this->assertSame('silver', \App\Support\PilgrimFrame::for($this->user));
        $this->actingAs($this->user)->get(route('profile'))->assertOk()
            ->assertSee('gold-frame is-silver', false)
            ->assertSee(__('giya.frames.title'))->assertSee(__('giya.frames.on_photo'));

        // A frame reward: gold.
        \App\Models\StampReward::create(['user_id' => $this->user->id, 'card_number' => 3, 'type' => 'frame', 'value' => 1,
            'title' => 'Faithful Pilgrim', 'granted_at' => now()]);
        \App\Support\PilgrimFrame::forget();
        $this->assertSame('gold', \App\Support\PilgrimFrame::for($this->user));

        // A year of Mass, every week: jubilee.
        $this->visitWeeksAgo(...range(14, 52));
        \App\Support\PilgrimFrame::forget();
        $this->assertSame('jubilee', \App\Support\PilgrimFrame::for($this->user));
        $this->actingAs($this->user)->get(route('profile'))->assertOk()
            ->assertSee('gold-frame is-jubilee', false)->assertSee('gold-frame is-jubilee is-mini', false);
    }

    public function test_with_the_demo_switch_off_check_in_and_collect_at_once(): void
    {
        $this->sundayMass('06:00:00', '07:00:00');   // it is 10 AM: no Mass now
        \App\Support\Presence::set(false);

        $this->massCheckIn(['lat' => 10.45, 'lng' => 123.75, 'church_id' => $this->church->id])->assertSessionHasNoErrors();
        $this->massCollect([])->assertSessionHasNoErrors();
        $this->assertSame(1, \App\Models\CardStamp::where('source', 'mass')->count());
    }

    public function test_the_mass_record_keeps_every_check_in_with_a_summary(): void
    {
        $this->massStamp();                                   // collected
        $this->travel(1)->days();
        \App\Models\MassCheckIn::create(['user_id' => $this->user->id, 'church_id' => $this->church->id, 'photo_url' => '/x.jpg',
            'starts_at' => now()->subHours(4), 'ends_at' => now()->subHours(3), 'checked_in_at' => now()->subHours(4)]);   // left early
        $admin = $this->person('admin@example.com', 'admin');

        $summary = \App\Support\MassRecord::summary('30', null);
        $this->assertSame([2, 1, 1, 0, 1], [$summary['checkins'], $summary['collected'], $summary['left'], $summary['removed'], $summary['pilgrims']]);
        $this->assertSame('Santo Niño', $summary['churches'][0]['name']);

        $this->actingAs($admin)->get(route('admin.passport', ['view' => 'mass', 'show' => 'record']))->assertOk()
            ->assertSee('Left early (never collected)')->assertSee('Check-in record')
            ->assertSee('Collected')->assertSee('Left early')->assertSee('Busiest days');

        $csv = $this->actingAs($admin)->get(route('admin.passport.mass.csv', ['range' => 'all']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Pilgrim,Email,Church', $csv);
        $this->assertSame(3, substr_count(trim($csv), "\n") + 1, 'A header and two check-ins.');
        $this->assertSame(1, \App\Models\ActivityLog::where('action', 'Downloaded the Mass check-in record')->count());
    }

    public function test_a_mass_check_in_done_in_time_but_sent_late_still_counts(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-13 10:20:00', 'Asia/Manila'));   // check-in closed at 9:45
        $this->sundayMass('09:30:00', '10:30:00');

        $this->massCheckIn()->assertSessionHasErrors('mass');                      // pressed now: too late
        $this->massCheckIn(['lat' => 10.29, 'lng' => 123.9, 'taken_at' => '2026-12-13T09:25:00+08:00'])->assertSessionHasNoErrors();
        $this->assertSame('09:25', \App\Models\MassCheckIn::sole()->checked_in_at->timezone('Asia/Manila')->format('H:i'));

        // A time from the future, or long ago, does not count.
        \App\Models\MassCheckIn::query()->delete();
        $this->massCheckIn(['lat' => 10.29, 'lng' => 123.9, 'taken_at' => '2026-12-13T06:00:00+08:00'])->assertSessionHasErrors('mass');
    }
}

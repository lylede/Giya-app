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
        // A Wednesday, so "this week" is plain.
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00', 'Asia/Manila'));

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

    /** A visit this many weeks ago (0 is this week). */
    private function visitWeeksAgo(int ...$weeks): void
    {
        foreach ($weeks as $w) {
            VisitHistory::create([
                'user_id' => $this->user->id, 'church_id' => $this->church->id,
                'visited_at' => now()->subWeeks($w), 'completion_status' => 'Completed',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function test_one_stamp_per_week_however_many_visits(): void
    {
        $this->visitWeeksAgo(0, 0, 0, 1, 3);

        $card = StampCard::for($this->user);

        $this->assertSame(3, $card['total']);
        $this->assertSame(3, $card['filled']);
        $this->assertSame(1, $card['card']);
        $this->assertTrue($card['stamped_now']);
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
        $this->assertStringContainsString(e(trans_choice('giya.profile.ach_weeks', 4, ['count' => 4])), $html);
        $this->assertStringContainsString(e(trans_choice('giya.stamps.streak', 4, ['count' => 4])), $html);
        $this->assertStringContainsString('4/8', $html, 'A locked streak badge shows how far along it is.');
    }

    public function test_admin_sets_the_reward_on_the_stamp_card_tab(): void
    {
        $admin = $this->person('admin@example.com', 'admin');

        $this->actingAs($admin)->get(route('admin.transactions', ['view' => 'stamps']))
            ->assertOk()->assertSee('Stamp card reward')->assertSee('Extra free itineraries');

        $this->actingAs($admin)->patch(route('admin.stamps.reward'), ['type' => 'discount', 'value' => 25])
            ->assertRedirect(route('admin.transactions', ['view' => 'stamps']));

        $this->assertSame(['discount', 25], StampCard::reward());

        $this->actingAs($admin)->patch(route('admin.stamps.reward'), ['type' => 'premium_month'])->assertRedirect();
        $this->assertSame(['premium_month', 30], StampCard::reward());
    }

    public function test_a_pilgrim_cannot_change_the_reward(): void
    {
        $this->actingAs($this->user)->patch(route('admin.stamps.reward'), ['type' => 'premium_month'])
            ->assertStatus(403);
    }
}

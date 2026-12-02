<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\ChurchCategory;
use App\Models\Itinerary;
use App\Models\ItineraryStop;
use App\Models\ItineraryType;
use App\Models\Notification;
use App\Models\User;
use App\Support\TripReminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** A trip planned for a later date waits under Upcoming and is reminded by push. */
class ScheduledTripTest extends TestCase
{
    use RefreshDatabase;

    private function devotee(): User
    {
        return User::create(['name' => 'T', 'email' => 't'.uniqid().'@example.com', 'password_hash' => bcrypt('secret'),
            'role' => 'devotee', 'status' => 'Active', 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function church(): Church
    {
        $cat = ChurchCategory::firstOrCreate(['name' => 'Church'], ['created_at' => now(), 'updated_at' => now()]);

        return Church::create(['name' => 'Test Parish', 'category_id' => $cat->id, 'location' => 'Cebu City',
            'municipality' => 'Cebu City', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function trip(User $u, ?string $date): Itinerary
    {
        $type = ItineraryType::firstOrCreate(['name' => 'Custom'], ['is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $trip = Itinerary::create(['user_id' => $u->id, 'itinerary_type_id' => $type->id, 'name' => 'Dec Trip',
            'status' => 'Upcoming', 'schedule_date' => $date, 'created_at' => now(), 'updated_at' => now()]);
        ItineraryStop::create(['itinerary_id' => $trip->id, 'church_id' => $this->church()->id, 'stop_order' => 1, 'is_visited' => false]);

        return $trip;
    }

    public function test_a_future_dated_trip_is_saved_to_upcoming_and_does_not_start(): void
    {
        $church = $this->church();
        $res = $this->actingAs($this->devotee())->post(route('plan.store'), [
            'name' => 'Later', 'type' => 'Custom', 'scheduled_date' => today()->addDays(15)->toDateString(),
            'stops' => [$church->name], 'stop_ids' => (string) $church->id,
        ]);

        $trip = Itinerary::firstOrFail();
        $res->assertRedirect(route('plan.index', ['trip' => $trip->id]));
        $this->assertSame('Upcoming', $trip->status);
    }

    public function test_a_trip_for_today_still_opens_the_pilgrimage(): void
    {
        $church = $this->church();
        $res = $this->actingAs($this->devotee())->post(route('plan.store'), [
            'name' => 'Now', 'type' => 'Custom', 'scheduled_date' => today()->toDateString(),
            'stops' => [$church->name], 'stop_ids' => (string) $church->id,
        ]);

        $res->assertRedirect(route('plan.show', Itinerary::firstOrFail()));
    }

    public function test_a_stop_cannot_be_checked_in_before_the_date(): void
    {
        $u = $this->devotee();
        $trip = $this->trip($u, today()->addDays(5)->toDateString());

        $this->actingAs($u)->postJson(route('plan.stop.visited'), ['stop_id' => $trip->stops()->first()->id])
            ->assertStatus(422)->assertJson(['reason' => 'not_yet']);
        $this->assertSame('Upcoming', $trip->fresh()->status);
    }

    public function test_reminders_go_out_at_the_set_hours_once(): void
    {
        $u = $this->devotee();
        $this->trip($u, '2026-12-17');
        $tz = TripReminders::TZ;

        $this->assertSame(0, TripReminders::deliverDue(Carbon::parse('2026-12-16 17:00', $tz)));
        $this->assertSame(1, TripReminders::deliverDue(Carbon::parse('2026-12-16 18:00', $tz)));
        $this->assertSame(0, TripReminders::deliverDue(Carbon::parse('2026-12-16 18:05', $tz)));
        $this->assertSame(1, TripReminders::deliverDue(Carbon::parse('2026-12-17 05:10', $tz)));
        $this->assertSame(1, TripReminders::deliverDue(Carbon::parse('2026-12-17 06:00', $tz)));
        $this->assertSame(3, Notification::where('user_id', $u->id)->where('type', 'itinerary')->count());
    }

    public function test_no_reminder_once_the_trip_has_started(): void
    {
        $u = $this->devotee();
        $trip = $this->trip($u, '2026-12-17');
        $trip->update(['status' => 'Active']);

        $this->assertSame(0, TripReminders::deliverDue(Carbon::parse('2026-12-17 06:00', TripReminders::TZ)));
    }
}

<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\ChurchCategory;
use App\Models\DevoteePreference;
use App\Models\Notification;
use App\Models\PushSubscription;
use App\Models\Schedule;
use App\Models\User;
use App\Support\EventPushReminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Fiestas and other dated events are pushed to everyone with notifications on. */
class EventPushRemindersTest extends TestCase
{
    use RefreshDatabase;

    private function subscriber(string $email): User
    {
        $u = User::create(['name' => 'E', 'email' => $email, 'password_hash' => bcrypt('secret'),
            'role' => 'user', 'status' => 'Active', 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        PushSubscription::create(['user_id' => $u->id, 'endpoint' => 'https://push.test/'.$email,
            'endpoint_hash' => PushSubscription::hashOf($email), 'p256dh' => 'k', 'auth' => 'a']);

        return $u;
    }

    private function event(string $type, string $date, bool $withChurch = true): Schedule
    {
        $church = null;
        if ($withChurch) {
            $cat = ChurchCategory::firstOrCreate(['name' => 'Church'], ['created_at' => now(), 'updated_at' => now()]);
            $church = Church::create(['name' => 'Santo Niño', 'category_id' => $cat->id, 'location' => 'Cebu City',
                'municipality' => 'Cebu City', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Schedule::create(['church_id' => $church?->id, 'event_name' => 'Sinulog Feast', 'event_type' => $type,
            'schedule_date' => $date, 'status' => 'Published', 'is_recurring' => false, 'location' => 'Cebu City',
            'created_at' => now(), 'updated_at' => now()]);
    }

    private function at(string $when): Carbon
    {
        return Carbon::parse($when, EventPushReminders::TZ);
    }

    public function test_every_subscriber_is_told_the_evening_before_and_the_morning_of_once(): void
    {
        $a = $this->subscriber('a@example.com');
        $b = $this->subscriber('b@example.com');
        $this->event('Feast Day', '2027-01-17');

        $this->assertSame(0, EventPushReminders::deliverDue($this->at('2027-01-16 17:00')));
        $this->assertSame(2, EventPushReminders::deliverDue($this->at('2027-01-16 18:00')));
        $this->assertSame(0, EventPushReminders::deliverDue($this->at('2027-01-16 18:05')));
        $this->assertSame(2, EventPushReminders::deliverDue($this->at('2027-01-17 06:00')));
        $this->assertSame(2, Notification::where('user_id', $a->id)->count());
    }

    public function test_a_town_festival_with_no_church_is_announced_too(): void
    {
        $this->subscriber('c@example.com');
        $this->event('Celebration', '2027-01-17', false);

        $this->assertSame(1, EventPushReminders::deliverDue($this->at('2027-01-17 07:00')));
    }

    public function test_masses_are_not_announced(): void
    {
        $this->subscriber('d@example.com');
        $this->event('Mass', '2027-01-17');

        $this->assertSame(0, EventPushReminders::deliverDue($this->at('2027-01-17 07:00')));
    }

    public function test_someone_who_turned_feast_day_alerts_off_is_skipped(): void
    {
        $off = $this->subscriber('off@example.com');
        $this->subscriber('on@example.com');
        DevoteePreference::create(['user_id' => $off->id, 'notify_feast_day' => false, 'created_at' => now(), 'updated_at' => now()]);
        $this->event('Feast Day', '2027-01-17');

        $this->assertSame(1, EventPushReminders::deliverDue($this->at('2027-01-17 07:00')));
        $this->assertSame(0, Notification::where('user_id', $off->id)->count());
    }
}

<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\ChurchCategory;
use App\Models\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A church's opening hours are its first Mass to its last Mass on the schedule. */
class ChurchMassHoursTest extends TestCase
{
    use RefreshDatabase;

    private function church(array $extra = []): Church
    {
        $cat = ChurchCategory::firstOrCreate(['name' => 'Church'], ['created_at' => now(), 'updated_at' => now()]);

        return Church::create(array_merge([
            'name' => 'Test Parish', 'category_id' => $cat->id, 'location' => 'Cebu City', 'municipality' => 'Cebu City',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }

    private function mass(Church $c, string $start, array $extra = []): Schedule
    {
        return Schedule::create(array_merge([
            'church_id' => $c->id, 'event_name' => 'Mass', 'event_type' => 'Mass', 'start_time' => $start,
            'status' => 'Active', 'created_at' => now(), 'updated_at' => now(), 'is_recurring' => true, 'recurrence' => 'Daily', 'recurrence_rule' => ['type' => 'daily'],
        ], $extra));
    }

    public function test_hours_run_from_the_first_mass_to_the_last_mass(): void
    {
        $c = $this->church(['opening_time' => '08:00', 'closing_time' => '09:00']);
        $this->mass($c, '18:00:00');
        $this->mass($c, '06:00:00');
        $this->mass($c, '12:10:00');

        $this->assertSame('6:00 AM - 6:00 PM', $c->fresh()->hours_label);
    }

    public function test_a_single_mass_is_just_that_time_and_no_mass_falls_back(): void
    {
        $one = $this->church();
        $this->mass($one, '07:30:00');
        $this->assertSame('7:30 AM', $one->fresh()->hours_label);

        $none = $this->church();
        $this->assertSame('Hours not listed', $none->fresh()->hours_label);
        $this->assertFalse($none->fresh()->hasHours());

        $typed = $this->church(['opening_time' => '05:00', 'closing_time' => '20:00']);
        $this->assertSame('5:00 AM - 8:00 PM', $typed->fresh()->hours_label);
    }
}

<?php

namespace Tests\Feature;

use App\Models\MaintenanceLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Past maintenance is listed in its own panel below, with the message pilgrims saw. */
class MaintenanceHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create(['name' => 'Giya Admin', 'email' => 'a@example.com', 'password_hash' => Hash::make('secret123'),
            'role' => 'admin', 'status' => 'Active', 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_run_is_recorded_when_turned_on_updated_while_on_and_closed_when_turned_off(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.system.maintenance'), ['state' => 'on', 'message' => 'Back soon'])->assertSessionHas('success');
        $this->assertSame(1, MaintenanceLog::count());
        $this->assertNull(MaintenanceLog::first()->ended_at);

        $this->actingAs($admin)->patch(route('admin.system.maintenance'), ['state' => 'on', 'message' => 'Upgrading the map']);
        $this->assertSame(1, MaintenanceLog::count());
        $this->assertSame('Upgrading the map', MaintenanceLog::first()->message);

        $this->actingAs($admin)->patch(route('admin.system.maintenance'), ['state' => 'off']);
        $run = MaintenanceLog::first();
        $this->assertNotNull($run->ended_at);
        $this->assertSame('Giya Admin', $run->ended_by);
    }

    public function test_the_page_lists_past_runs_with_their_message(): void
    {
        MaintenanceLog::create(['started_at' => now()->subDays(2), 'ended_at' => now()->subDays(2)->addHour(),
            'started_by' => 'Lyle', 'message' => 'Moving to a faster server']);

        $this->actingAs($this->admin())->get(route('admin.system'))->assertOk()
            ->assertSee('Maintenance history')
            ->assertSee('Moving to a faster server')
            ->assertSee('Turned on by Lyle');
    }

    public function test_turning_it_on_puts_the_message_in_the_history_straight_away(): void
    {
        $admin = $this->admin();   // one admin: a second create() would repeat the email
        $this->actingAs($admin)->patch(route('admin.system.maintenance'), ['state' => 'on', 'message' => 'Right now only']);

        $this->actingAs($admin)->get(route('admin.system'))->assertOk()
            ->assertSee('On now')
            ->assertSee('Right now only');
    }
}

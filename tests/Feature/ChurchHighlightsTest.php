<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\ChurchCategory;
use App\Models\ChurchHighlight;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * What to see at a church (panel revision, Montecillo): admins add
 * highlights in the church's panel; they show on the church page, and the
 * first is the "Find the highlight" visit quest.
 */
class ChurchHighlightsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'admin'): User
    {
        return User::create([
            'name' => 'Giya Administrator', 'email' => $role.'@example.com', 'password_hash' => bcrypt('secret'),
            'role' => $role, 'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function church(): Church
    {
        $cat = ChurchCategory::firstOrCreate(['name' => 'Basilica'], ['created_at' => now(), 'updated_at' => now()]);

        return Church::create([
            'name' => 'Basilica del Santo Niño', 'category_id' => $cat->id, 'location' => 'Cebu City',
            'latitude' => 10.29, 'longitude' => 123.90, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_an_admin_adds_edits_and_removes_a_highlight(): void
    {
        $admin = $this->admin();
        $church = $this->church();

        $this->actingAs($admin)->post(route('admin.highlights.store', $church), [
            'title' => 'The image of the Santo Niño', 'description' => 'Given in 1521.', 'where_to_look' => 'Beside the main altar',
        ])->assertRedirect(route('admin.destinations', ['focus' => $church->id, 'panel' => 'highlights']))
          ->assertSessionHas('success');

        $h = ChurchHighlight::sole();
        $this->actingAs($admin)->getJson(route('admin.destinations.panel', $church))
            ->assertJsonPath('highlights.items.0.title', 'The image of the Santo Niño')
            ->assertJsonPath('highlights.items.0.where', 'Beside the main altar');

        $this->actingAs($admin)->patch(route('admin.highlights.update', $h), ['title' => 'The Santo Niño de Cebu'])->assertRedirect();
        $this->assertSame('The Santo Niño de Cebu', $h->fresh()->title);
        $this->assertNull($h->fresh()->where_to_look);

        $this->actingAs($admin)->delete(route('admin.highlights.destroy', $h))->assertRedirect();
        $this->assertSame(0, ChurchHighlight::count());
    }

    public function test_the_church_page_shows_what_to_see(): void
    {
        $church = $this->church();
        ChurchHighlight::create(['church_id' => $church->id, 'title' => 'Magellan\'s Cross', 'description' => 'Planted in 1521.', 'where_to_look' => 'Next door']);

        $this->actingAs($this->admin('devotee'))->get(route('churches.show', $church))->assertOk()
            ->assertSee(__('giya.church.what_to_see'))
            ->assertSee('Magellan&#039;s Cross', false)
            ->assertSee('Next door');
    }

    public function test_the_panel_has_a_highlights_tab_and_window(): void
    {
        $this->actingAs($this->admin())->get(route('admin.destinations'))->assertOk()
            ->assertSee('data-tab="highlights"', false)
            ->assertSee('id="hlModal"', false);
    }

    public function test_only_admins_manage_highlights(): void
    {
        $church = $this->church();

        $this->actingAs($this->admin('devotee'))->post(route('admin.highlights.store', $church), ['title' => 'X'])
            ->assertStatus(403);
        $this->assertSame(0, ChurchHighlight::count());
    }
}

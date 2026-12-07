<?php

namespace Tests\Feature;

use App\Models\Church;
use App\Models\ChurchCategory;
use App\Models\ChurchService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A church's sacraments and services with their fees: admins keep them in
 * the church's panel (Services tab); pilgrims see them on the church page.
 */
class ChurchServicesTest extends TestCase
{
    use RefreshDatabase;

    private function person(string $role = 'admin'): User
    {
        return User::create([
            'name' => 'Person '.$role, 'email' => $role.'@example.com', 'password_hash' => bcrypt('secret'),
            'role' => $role, 'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function church(string $name = 'Basilica del Santo Niño'): Church
    {
        $cat = ChurchCategory::firstOrCreate(['name' => 'Basilica'], ['created_at' => now(), 'updated_at' => now()]);

        return Church::create([
            'name' => $name, 'category_id' => $cat->id, 'location' => 'Cebu City', 'contact_phone' => '(032) 255-6697',
            'latitude' => 10.29, 'longitude' => 123.90, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_an_admin_adds_edits_and_removes_a_service(): void
    {
        $admin = $this->person();
        $church = $this->church();

        $this->actingAs($admin)->post(route('admin.services.store', $church), [
            'kind' => 'baptism', 'price_min' => 500, 'price_note' => 'Per child',
            'schedule' => 'Sundays, 11:00 AM', 'requirements' => "Birth certificate (PSA)\nGodparents' confirmation certificates",
            'how_to' => 'Register at the office two weeks before.', 'is_active' => '1',
        ])->assertRedirect(route('admin.destinations', ['focus' => $church->id, 'panel' => 'services']));

        $sv = ChurchService::sole();
        $this->assertSame('₱500', $sv->priceLabel());
        $this->assertCount(2, $sv->requirementList());

        $this->actingAs($admin)->getJson(route('admin.destinations.panel', $church))->assertOk()
            ->assertJsonPath('services.items.0.title', 'Baptism')->assertJsonPath('services.items.0.price', '₱500');

        $this->actingAs($admin)->patch(route('admin.services.update', $sv), ['kind' => 'baptism', 'price_min' => 500, 'price_max' => 1500, 'is_active' => '1'])->assertRedirect();
        $this->assertSame('₱500 to ₱1,500', $sv->fresh()->priceLabel());

        $this->actingAs($admin)->patch(route('admin.services.update', $sv), ['kind' => 'baptism', 'price_min' => 900, 'price_max' => 100])
            ->assertSessionHasErrors('price_max');
        $this->actingAs($admin)->post(route('admin.services.store', $church), ['kind' => 'other'])->assertSessionHasErrors('name');

        $this->actingAs($admin)->delete(route('admin.services.destroy', $sv))->assertRedirect();
        $this->assertSame(0, ChurchService::count());
    }

    public function test_the_usual_four_and_copying_from_another_church(): void
    {
        $admin = $this->person();
        $first = $this->church();
        $second = $this->church('Sto. Rosario Parish');

        $this->actingAs($admin)->post(route('admin.services.fill', $first))->assertRedirect();
        $this->assertSame(['baptism', 'confirmation', 'wedding', 'funeral'], $first->services()->pluck('kind')->all());
        $baptism = $first->services()->first();
        $this->assertSame('₱500 to ₱1,500', $baptism->priceLabel());
        $this->assertTrue($baptism->is_estimate);

        // Again: nothing doubles up.
        $this->actingAs($admin)->post(route('admin.services.fill', $first))->assertRedirect();
        $this->assertSame(4, $first->services()->count());

        $first->services()->where('kind', 'wedding')->update(['price_min' => 5000, 'price_max' => null, 'is_estimate' => false]);
        $this->actingAs($admin)->post(route('admin.services.fill', $second), ['from' => $first->id])->assertRedirect();
        $this->assertSame('₱5,000', $second->services()->where('kind', 'wedding')->first()->priceLabel());

        $this->actingAs($this->person('devotee'))->post(route('admin.services.fill', $second))->assertStatus(403);
    }

    public function test_estimates_fill_only_what_has_no_price_and_show_as_estimates(): void
    {
        $admin = $this->person();
        $church = $this->church();
        $church->services()->create(['kind' => 'baptism', 'price_min' => 300, 'price_note' => 'Our own fee', 'is_active' => true]);
        $church->services()->create(['kind' => 'wedding', 'schedule' => 'Saturdays', 'is_active' => true]);

        $this->assertSame(3, ChurchService::fillEstimates($church));

        $baptism = $church->services()->where('kind', 'baptism')->sole();
        $this->assertSame('₱300', $baptism->priceLabel());
        $this->assertFalse($baptism->is_estimate);
        $this->assertSame('Our own fee', $baptism->price_note);

        $wedding = $church->services()->where('kind', 'wedding')->sole();
        $this->assertSame('₱5,000 to ₱20,000', $wedding->priceLabel());
        $this->assertTrue($wedding->is_estimate);
        $this->assertSame('Saturdays', $wedding->schedule);
        $this->assertSame(4, $church->services()->count());
        $this->assertSame(0, ChurchService::fillEstimates($church));

        $this->actingAs($admin)->getJson(route('admin.destinations.panel', $church))->assertOk()
            ->assertJsonPath('services.items.1.estimate', true);
        $this->get(route('churches.show', $church))->assertOk()
            ->assertSee(__('giya.svc.estimate'))->assertSee(__('giya.svc.estimate_note'));

        // The admin confirms the parish fee: no longer an estimate.
        $this->actingAs($admin)->patch(route('admin.services.update', $wedding), ['kind' => 'wedding', 'price_min' => 7000, 'is_active' => '1'])->assertRedirect();
        $this->assertFalse($wedding->fresh()->is_estimate);
        $this->actingAs($admin)->patch(route('admin.services.update', $wedding), ['kind' => 'wedding', 'is_estimate' => '1', 'is_active' => '1'])->assertRedirect();
        $this->assertFalse($wedding->fresh()->is_estimate, 'No fee, nothing to estimate.');
    }

    public function test_pilgrims_see_the_services_on_the_church_page(): void
    {
        $church = $this->church();
        $church->services()->create(['kind' => 'wedding', 'price_min' => 8000, 'price_max' => 12000, 'schedule' => 'By appointment',
            'requirements' => "Baptismal certificates\nPre-Cana seminar", 'is_active' => true]);
        $church->services()->create(['kind' => 'funeral', 'name' => 'Funeral Mass', 'is_active' => true]);
        $church->services()->create(['kind' => 'blessing', 'price_min' => 300, 'is_active' => false]);

        $this->actingAs($this->person('devotee'))->get(route('churches.show', $church))->assertOk()
            ->assertSee(__('giya.svc.tab'))->assertSee(__('giya.svc.k_wedding'))
            ->assertSee('₱8,000 to ₱12,000')->assertSee('Pre-Cana seminar')
            ->assertSee('Funeral Mass')->assertSee(__('giya.svc.price_ask'))
            ->assertDontSee(__('giya.svc.k_blessing'))
            ->assertSee(__('giya.svc.office_title'))->assertSee('tel:', false);
    }
}

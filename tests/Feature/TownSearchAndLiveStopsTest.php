<?php

namespace Tests\Feature;

use App\Http\Controllers\ItineraryStopController;
use App\Models\Church;
use App\Models\ChurchCategory;
use App\Models\Itinerary;
use App\Models\ItineraryStop;
use App\Models\ItineraryType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TownSearchAndLiveStopsTest extends TestCase
{
    use RefreshDatabase;

    public function test_catmon_search_returns_every_active_church_even_beyond_eight(): void
    {
        $category = ChurchCategory::firstOrCreate(['name' => 'Church']);
        for ($i = 1; $i <= 12; $i++) {
            Church::create(['name' => "Parish $i", 'category_id' => $category->id,
                'municipality' => 'Catmon', 'location' => 'Barangay Centre',
                'latitude' => 10.6, 'longitude' => 124.0, 'is_active' => true]);
        }
        Church::create(['name' => 'Hidden Parish', 'category_id' => $category->id,
            'municipality' => 'Catmon', 'is_active' => false]);
        Church::create(['name' => 'Other Parish', 'category_id' => $category->id,
            'municipality' => 'Cebu City', 'is_active' => true]);
        $user = User::create(['name' => 'Searcher', 'email' => 'search@example.test',
            'password_hash' => bcrypt('test-password'), 'role' => 'devotee', 'status' => 'Active']);
        $result = $this->actingAs($user)->getJson(route('search.churches', ['q' => 'catmon']))
            ->assertOk()->assertJsonCount(12, 'items')->json('items');
        $this->assertNotContains('Hidden Parish', array_column($result, 'name'));
        $this->assertNotContains('Other Parish', array_column($result, 'name'));
    }

    public function test_live_stop_response_contains_new_order_and_map_coordinates(): void
    {
        $user = User::create(['name' => 'Tester', 'email' => 'live@example.test',
            'password_hash' => bcrypt('test-password'), 'role' => 'devotee', 'status' => 'Active']);
        $category = ChurchCategory::firstOrCreate(['name' => 'Church']);
        $type = ItineraryType::firstOrCreate(['name' => 'Custom'], ['is_active' => true]);
        $trip = Itinerary::create(['name' => 'Catmon Pilgrimage', 'user_id' => $user->id,
            'itinerary_type_id' => $type->id, 'status' => 'Active']);
        $ids = [];
        foreach ([10.3, 10.7, 10.5] as $i => $lat) {
            $church = Church::create(['name' => 'Stop '.$i, 'category_id' => $category->id,
                'location' => 'Catmon', 'latitude' => $lat, 'longitude' => 124.0, 'is_active' => true]);
            $ids[] = ItineraryStop::create(['itinerary_id' => $trip->id, 'church_id' => $church->id,
                'stop_order' => $i + 1, 'is_visited' => false])->id;
        }
        $this->actingAs($user)->postJson(route('plan.stops.arrange', $trip),
            ['mode' => 'nearest', 'lat' => 10.2, 'lng' => 124.0])
            ->assertOk()->assertJsonPath('stops.0.id', $ids[0])
            ->assertJsonPath('stops.1.id', $ids[2])->assertJsonPath('stops.1.order', 2)
            ->assertJsonPath('stops.1.lat', 10.5)->assertJsonPath('stops.1.lng', 124);
        $this->actingAs($user)->postJson(route('plan.stops.arrange', $trip),
            ['mode' => 'farthest', 'lat' => 10.2, 'lng' => 124.0])
            ->assertOk()->assertJsonPath('stops.0.id', $ids[1])->assertJsonPath('stops.0.order', 1);
    }

    public function test_nearest_and_farthest_orders_do_not_zigzag_back_across_cebu(): void
    {
        $points = [1 => [10.3, 123.9], 2 => [10.7, 123.9], 3 => [10.5, 123.9], 4 => [10.9, 123.9]];
        $this->assertSame([1, 3, 2, 4], ItineraryStopController::travelOrder($points, [10.2, 123.9], 'nearest'));
        $this->assertSame([4, 2, 3, 1], ItineraryStopController::travelOrder($points, [10.2, 123.9], 'farthest'));
    }
}

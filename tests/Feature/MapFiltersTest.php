<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ChurchController;
use App\Models\Church;
use App\Models\ChurchCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The map's filters, and what each one promises.
 *
 * All means all. It did not: with a position it returned only churches within
 * ten kilometres, which made it a second copy of Near, and without one it
 * returned only three of the five categories - so a Cathedral or a Heritage
 * church was in neither. Two different ways of being not-all, in the filter
 * named All.
 *
 * Major is the principal church of each town. Which church that is, is a
 * judgement about the place rather than a rule, so it is a flag an admin
 * ticks; the municipality it belongs to is a column, not a guess made afresh
 * each time an address is read.
 */
class MapFiltersTest extends TestCase
{
    use RefreshDatabase;

    private function devotee(): User
    {
        return User::create([
            'name' => 'Lyle', 'email' => 'lyle@example.com',
            'password_hash' => bcrypt('secret'), 'role' => 'devotee',
            'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin', 'email' => 'admin@example.com',
            'password_hash' => bcrypt('secret'), 'role' => 'admin',
            'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function church(string $name, string $category, string $location, array $extra = []): Church
    {
        $cat = ChurchCategory::firstOrCreate(
            ['name' => $category], ['created_at' => now(), 'updated_at' => now()]
        );

        /* array_merge, not +. The + operator keeps the left-hand value for a
           key both sides have, so an is_active override was silently ignored
           and the "hidden churches stay off the map" assertion was testing a
           church that was never hidden. */
        return Church::create(array_merge([
            'name' => $name, 'category_id' => $cat->id, 'location' => $location,
            'latitude' => 10.29, 'longitude' => 123.90, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }

    /* ── All ────────────────────────────────────────────────────────── */

    /**
     * Every active church reaches the page, whatever its category.
     *
     * The filtering itself is JavaScript and PHPUnit cannot run it, but it can
     * only ever hide what it was given - so a church missing from the markers
     * is a church All can never show, whatever the script does.
     */
    public function test_every_active_church_is_on_the_page(): void
    {
        $this->church('Basilica del Santo Nino', 'Basilica', 'Cebu City');
        $this->church('Cebu Metropolitan Cathedral', 'Cathedral', 'Cebu City');
        $this->church("Magellan's Cross", 'Heritage', 'Cebu City');
        $this->church('Simala Shrine', 'Shrine', 'Lindogon, Sibonga, Cebu');
        $this->church('Closed Chapel', 'Chapel', 'Cebu City', ['is_active' => false]);

        $html = $this->actingAs($this->devotee())->get(route('map'))->assertOk()->getContent();

        foreach (['Basilica del Santo Nino', 'Cebu Metropolitan Cathedral', 'Simala Shrine'] as $name) {
            $this->assertStringContainsString($name, $html, "$name is not on the map at all.");
        }

        // Heritage has no chip of its own, which is not the same as being gone.
        $this->assertStringContainsString("Magellan", $html,
            'A church whose category has no chip must still reach All.');

        // Hidden is the one thing that does keep a church off the map.
        $this->assertStringNotContainsString('Closed Chapel', $html);
    }

    /** The script's All branch hides nothing. */
    public function test_the_all_filter_filters_nothing(): void
    {
        $this->church('Basilica del Santo Nino', 'Basilica', 'Cebu City');

        $html = $this->actingAs($this->devotee())->get(route('map'))->assertOk()->getContent();

        /* The assertion is the branch, because no assertion about the markup
           can see what the filter does with them. It reads: under All, every
           church is kept - not "every church within the radius", which is
           what it used to say and what made All a copy of Near. */
        $this->assertMatchesRegularExpression(
            "/if \(category === 'All'\) \{\s*return true;/",
            $html,
            'All must keep every church.'
        );
    }

    /**
     * A category chip filters by category, and by nothing else.
     *
     * It used to be paired with the radius, which was a third quiet way of
     * hiding churches: pressing Basilica told a devotee in Cebu City they had
     * none, when what they had was none within ten kilometres.
     */
    public function test_a_category_chip_is_not_also_a_radius(): void
    {
        $this->church('Basilica del Santo Nino', 'Basilica', 'Cebu City');

        $html = $this->actingAs($this->devotee())->get(route('map'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/return normalizedChurchCategory === normalizedCategory;\s*\}\);/',
            $html,
            'A category chip must not be gated by the radius as well.'
        );
        $this->assertDoesNotMatchRegularExpression(
            '/return inRadius && normalizedChurchCategory === normalizedCategory;/',
            $html
        );
    }

    /* ── Major ──────────────────────────────────────────────────────── */

    public function test_the_major_chip_appears_only_when_a_church_carries_the_flag(): void
    {
        $this->church('Ordinary Parish', 'Church', 'Cebu City');

        $user = $this->devotee();

        $without = $this->actingAs($user)->get(route('map'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-cat="Major"', $without,
            'An empty filter teaches the devotee the app is broken.');

        $this->church('Cebu Metropolitan Cathedral', 'Cathedral', 'Cebu City', [
            'municipality' => 'Cebu City', 'is_major' => true,
        ]);

        $with = $this->actingAs($user)->get(route('map'))->assertOk()->getContent();
        $this->assertStringContainsString('data-cat="Major"', $with);
        $this->assertStringContainsString(__('giya.map.cat_major'), $with);
    }

    /** The flag and the town both reach the script, or the chip cannot work. */
    /**
     * The Major chip has a branch of its own in the filter.
     *
     * This is the half of the feature a merge loses quietly. The markers test
     * below catches the controller half, and the All and radius tests catch a
     * wholesale revert of filtered() - but a resolution that keeps All and Near
     * and drops only Major leaves every test green and the chip empty, which is
     * exactly what shipped.
     *
     * The assertion is the branch rather than the rendered list, because the
     * list is built by JavaScript and PHPUnit never runs it. That is a real
     * limit: this proves the code is present, not that clicking works. What
     * proves clicking works is opening the page.
     */
    public function test_the_major_filter_has_a_branch_that_reads_the_flag(): void
    {
        Church::query()->update(['is_major' => true]);

        $html = $this->actingAs($this->devotee())->get(route('map'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            "/if \\(category === 'Major'\\)\\s*\\{[^}]*?return c\\.major === true/",
            $html,
            'Major must filter on the marker flag. Without this branch the chip '
            .'falls through to the category comparison, no church has the '
            .'category "Major", and the list is silently empty.'
        );

        /* And the town is what each result stands for, so it is shown. */
        $this->assertStringContainsString('mx-tag is-town', $html,
            'A Major result says which town it is the principal church of.');
    }

    /** The map opens on Major (one main church per town), with Near second. */
    public function test_the_map_opens_on_major_when_there_are_major_churches(): void
    {
        $this->church('Cebu Metropolitan Cathedral', 'Cathedral', 'Cebu City', [
            'municipality' => 'Cebu City', 'is_major' => true,
        ]);

        $html = $this->actingAs($this->devotee())->get(route('map'))->assertOk()->getContent();

        $this->assertStringContainsString("let category = HAS_MAJORS ? 'Major' : 'Near';", $html);
        $this->assertStringContainsString('const HAS_MAJORS = true;', $html);
        $this->assertLessThan(strpos($html, 'data-cat="Near"'), strpos($html, 'data-cat="Major"'), 'Major comes first, Near second.');
    }

    public function test_the_markers_carry_the_town_and_the_flag(): void
    {
        $this->church('Simala Shrine', 'Shrine', 'Lindogon, Sibonga, Cebu', [
            'municipality' => 'Sibonga', 'is_major' => true,
        ]);

        $html = $this->actingAs($this->devotee())->get(route('map'))->assertOk()->getContent();

        $this->assertStringContainsString('"town":"Sibonga"', $html);
        $this->assertStringContainsString('"major":true', $html);
    }

    /* ── reading the town out of an address ─────────────────────────── */

    /**
     * The longer name has to be tried first.
     *
     * "Lapu-Lapu City" contains no "Cebu City", but plenty of Cebu addresses
     * name both the town and the province, and a list walked in the wrong
     * order files half the map under whichever name it happens to reach
     * first.
     */
    public function test_the_town_is_read_out_of_an_address(): void
    {
        $this->assertSame('Sibonga', ChurchController::townIn('Lindogon, Sibonga, Cebu'));
        $this->assertSame('Mandaue City', ChurchController::townIn('A.C. Cortes Ave, Mandaue City'));
        $this->assertSame('Lapu-Lapu City', ChurchController::townIn('Poblacion, Lapu-Lapu City'));
        $this->assertSame('Cebu City', ChurchController::townIn('P. Burgos St, Cebu City'));

        // Nothing recognisable is left blank rather than guessed at: a blank
        // is a question someone can answer.
        $this->assertNull(ChurchController::townIn('Somewhere else entirely'));
        $this->assertNull(ChurchController::townIn(null));
    }

    /**
     * A town whose name contains another town's must still win.
     *
     * 'Bantayan' is inside 'Daanbantayan'. Taken in the order the list was
     * written, every Daanbantayan address was filed under Bantayan - a town
     * three hours away, on a different island, and nothing said so.
     */
    public function test_the_longer_town_name_wins(): void
    {
        $this->assertSame('Daanbantayan', ChurchController::townIn('Poblacion, Daanbantayan, Cebu'));
        $this->assertSame('Bantayan', ChurchController::townIn('Bantayan, Cebu'));
    }

    /**
     * And no town in the list can be shadowed by another, however the list is
     * edited later. The rule is what is tested, not the one pair that broke.
     */
    public function test_no_town_in_the_list_can_shadow_another(): void
    {
        foreach (ChurchController::TOWNS as $town) {
            $this->assertSame(
                $town,
                ChurchController::townIn("Somewhere, $town, Cebu"),
                "An address in $town is read as a different town."
            );
        }
    }

    /* ── the admin screen, which is where the flag is set ───────────── */

    public function test_an_admin_can_mark_a_church_major(): void
    {
        ChurchCategory::firstOrCreate(['name' => 'Cathedral'],
            ['created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->admin())->post(route('admin.destinations.store'), [
            'name'         => 'Cebu Metropolitan Cathedral',
            'category'     => 'Cathedral',
            'location'     => 'Cebu City',
            'municipality' => 'Cebu City',
            'is_major'     => '1',
            'latitude'     => 10.2985,
            'longitude'    => 123.9028,
        ])->assertRedirect();

        $church = Church::where('name', 'Cebu Metropolitan Cathedral')->firstOrFail();

        $this->assertTrue((bool) $church->is_major);
        $this->assertSame('Cebu City', $church->municipality);
    }

    /** Left blank, the town is read from the address rather than lost. */
    public function test_a_blank_municipality_is_read_from_the_address(): void
    {
        ChurchCategory::firstOrCreate(['name' => 'Shrine'],
            ['created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->admin())->post(route('admin.destinations.store'), [
            'name'      => 'Simala Shrine',
            'category'  => 'Shrine',
            'location'  => 'Lindogon, Sibonga, Cebu',
            'latitude'  => 10.02,
            'longitude' => 123.53,
        ])->assertRedirect();

        $this->assertSame('Sibonga',
            Church::where('name', 'Simala Shrine')->value('municipality'));
    }

    /** The form has no major box any more: an edit keeps the flag. */
    public function test_editing_keeps_the_major_flag(): void
    {
        $church = $this->church('Cebu Metropolitan Cathedral', 'Cathedral', 'Cebu City', [
            'municipality' => 'Cebu City', 'is_major' => true,
        ]);

        $this->actingAs($this->admin())->post(route('admin.destinations.store'), [
            'church_id' => $church->id,
            'name'      => $church->name,
            'category'  => 'Cathedral',
            'location'  => 'Cebu City',
        ])->assertRedirect();

        $this->assertTrue((bool) $church->fresh()->is_major);
        $this->assertSame('Cebu City', $church->fresh()->municipality);
    }

    /** A new parish in a town that already has its main church is not one. */
    public function test_a_new_parish_is_main_only_when_the_town_has_none(): void
    {
        ChurchCategory::firstOrCreate(['name' => 'Church'], ['created_at' => now(), 'updated_at' => now()]);
        $this->church('Cebu Metropolitan Cathedral', 'Cathedral', 'Cebu City', [
            'municipality' => 'Cebu City', 'is_major' => true,
        ]);

        $admin = $this->admin();
        foreach (['Sto. Rosario Parish' => 'Cebu City', 'Liloan Parish' => 'Liloan'] as $name => $town) {
            $this->actingAs($admin)->post(route('admin.destinations.store'), [
                'name' => $name, 'category' => 'Church', 'location' => $town,
            ])->assertRedirect();
        }

        $this->assertFalse((bool) Church::where('name', 'Sto. Rosario Parish')->value('is_major'));
        $this->assertTrue((bool) Church::where('name', 'Liloan Parish')->value('is_major'));
        $this->assertSame('Liloan', Church::where('name', 'Liloan Parish')->value('municipality'));
    }

    /** Major and featured are different questions and stay apart. */
    public function test_major_is_not_featured(): void
    {
        $church = $this->church('Cebu Metropolitan Cathedral', 'Cathedral', 'Cebu City', [
            'municipality' => 'Cebu City', 'is_major' => true, 'is_featured' => false,
        ]);

        $this->assertTrue(Church::major()->whereKey($church->id)->exists());
        $this->assertFalse(Church::featured()->whereKey($church->id)->exists());
    }

    /** A church an admin published is in the list even before it has a pin; a Draft is not. */
    public function test_published_churches_without_a_pin_are_still_listed(): void
    {
        $this->church('Pinless Parish', 'Church', 'Liloan', ['latitude' => null, 'longitude' => null]);
        $this->church('Draft Parish', 'Church', 'Liloan', ['is_active' => false]);

        $html = $this->actingAs($this->devotee())->get(route('map'))->assertOk()->getContent();

        $this->assertStringContainsString('Pinless Parish', $html);
        $this->assertMatchesRegularExpression('/"name":"Pinless Parish".*?"lat":null/s', $html);
        $this->assertStringNotContainsString('Draft Parish', $html, 'A Draft stays hidden until it is published.');
        $this->assertStringContainsString('data-show-all', $html, 'Major offers the rest of the churches.');
        $this->assertStringContainsString("if (query && (category === 'Major' || category === 'Near'))", $html, 'A search looks through every church.');
    }

    /** Tapping a pin on a phone must not carry the page down to the list. */
    public function test_tapping_a_pin_does_not_scroll_the_page(): void
    {
        $html = $this->actingAs($this->devotee())->get(route('map'))->assertOk()->getContent();

        $start = strpos($html, 'onSelect: function (id)');
        $body = substr($html, $start, strpos($html, 'onRoute:', $start) - $start);

        $this->assertStringNotContainsString('scrollIntoView', $body, 'scrollIntoView moves the whole page on a phone.');
        $this->assertStringContainsString('listBox.scrollTo', $body, 'Only the list scrolls, inside itself.');
    }

    /** Phones get the Google Maps shape: full-screen map, floating search, a bottom sheet with a church card. */
    public function test_the_map_has_a_bottom_sheet_for_phones(): void
    {
        $html = $this->actingAs($this->devotee())->get(route('map'))->assertOk()->getContent();

        $this->assertStringContainsString('data-page="map"', $html, 'Scopes the phone layout to this page.');
        $this->assertStringContainsString('id="sheetGrab"', $html);
        $this->assertStringContainsString('id="churchCard"', $html);
        $this->assertStringContainsString("sheet: function () { return phone.matches; }", $html, 'On phones a pin opens the card, not a popup.');
        foreach (['data-card-dir', 'data-card-add', 'see_details'] as $action) {
            $this->assertStringContainsString($action, $html, "The card has $action.");
        }
    }
}

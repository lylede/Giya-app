<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Each kind of stamp has its own edge and ink: a trip the curly circle
 * (violet), Mass an octagon with a chalice (green), an event a star edge
 * (gold). A church's own stamp keeps the curly circle in GIYA red.
 */
class StampKindsTest extends TestCase
{
    private function seal(string $glyph): string
    {
        return view('passport.seal', ['title' => 'Holy Thursday', 'place' => 'Cebu', 'date' => Carbon::parse('2026-12-08'),
            'glyph' => $glyph, 'id' => 't'.$glyph])->render();
    }

    public function test_each_kind_has_its_own_stamp(): void
    {
        $this->assertStringContainsString('is-trip', $this->seal('route'));
        $this->assertStringContainsString('is-church', $this->seal('cross'));

        $mass = $this->seal('mass');
        $this->assertStringContainsString('is-mass', $mass);
        $this->assertStringContainsString('pb-seal-knock', $mass, 'The chalice and host.');

        $event = $this->seal('star');
        $this->assertStringContainsString('is-event', $event);
        $this->assertStringNotContainsString('pb-seal-knock', $event);
    }

    public function test_a_stamp_not_earned_yet_is_dashed(): void
    {
        $html = view('passport.seal', ['title' => 'Trip', 'place' => 'Cebu', 'date' => null, 'glyph' => 'mass', 'id' => 'p1'])->render();
        $this->assertStringContainsString('is-pending', $html);
        $this->assertStringContainsString('stroke-dasharray="7 7"', $html);
    }

    public function test_wax_seals_take_the_ink_of_their_kind(): void
    {
        foreach (['trip' => 'is-trip', 'visita' => 'is-trip', 'mass' => 'is-mass', 'event' => 'is-event', 'feast' => 'is-feast', 'admin' => 'is-admin'] as $kind => $class) {
            $this->assertStringContainsString('wax-seal '.$class, view('passport.wax', ['kind' => $kind])->render());
        }
    }

    public function test_a_mass_stamp_shows_the_mass_stamp(): void
    {
        $this->assertSame('mass', (new \App\Models\CardStamp(['source' => 'mass']))->what()['glyph']);
    }
}

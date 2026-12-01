<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Visita Iglesia has no church limit: no upgrade offer, no padlock, on any
 * account. There is no Add Church button either - each church has a swap
 * button that opens the slide bar of every church to go to another instead.
 */
class VisitaFreeTierTest extends TestCase
{
    use RefreshDatabase;

    private function devotee(string $email): User
    {
        return User::create(['name' => 'V', 'email' => $email, 'password_hash' => bcrypt('secret'),
            'role' => 'devotee', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_free_account_has_no_church_limit_alert_or_padlock(): void
    {
        $html = $this->actingAs($this->devotee('free@example.com'))->get(route('plan.visita'))->assertOk()->getContent();

        $this->assertStringNotContainsString('id="viUpgrade"', $html);
        $this->assertStringNotContainsString('FREE_MAX', $html);
        $this->assertStringNotContainsString('upsell()', $html);
        $this->assertStringNotContainsString('viPlusLock', $html);
        $this->assertStringNotContainsString('vi-lock', $html);
    }

    public function test_there_is_no_add_church_button_and_each_church_has_a_swap_button(): void
    {
        $html = $this->actingAs($this->devotee('swap@example.com'))->get(route('plan.visita'))->assertOk()->getContent();

        $this->assertStringNotContainsString('GiyaVisita.openPicker()', $html);
        $this->assertStringNotContainsString(__('giya.plan.add_church'), $html);
        $this->assertStringContainsString('class="vi-swap"', $html);
        $this->assertStringContainsString('GiyaVisita.openSwap(', $html);
        // The slide bar lists every church.
        $this->assertStringContainsString('id="addPicker"', $html);
        $this->assertStringContainsString('let shown = all.slice();', $html);
    }

    public function test_the_swap_sheet_colours_churches_by_distance_with_a_legend_above_the_search(): void
    {
        $html = $this->actingAs($this->devotee('legend@example.com'))->get(route('plan.visita'))->assertOk()->getContent();

        $this->assertStringContainsString('class="vi-legend"', $html);
        foreach (['picker_near', 'picker_mid', 'picker_far'] as $k) {
            $this->assertStringContainsString(__('giya.plan.'.$k), $html);
        }
        $this->assertLessThan(strpos($html, 'class="vi-sheet-search"'), strpos($html, 'class="vi-legend"'));
        $this->assertStringContainsString("'is-near'", $html);
    }
}

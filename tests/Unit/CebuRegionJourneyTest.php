<?php

namespace Tests\Unit;

use App\Support\CebuRegion;
use PHPUnit\Framework\TestCase;

class CebuRegionJourneyTest extends TestCase
{
    public function test_a_trip_lists_the_parts_of_cebu_on_the_way_in_order(): void
    {
        $trip = CebuRegion::journey("if im from santander and im going to bantayan island what churches do you suggest to stop");

        $this->assertSame('south', $trip['from']);
        $this->assertSame('bantayan', $trip['to']);
        $this->assertSame('santander', $trip['origin']);
        $this->assertSame(['south', 'metro', 'north', 'bantayan'], $trip['regions']);
    }

    public function test_other_ways_of_saying_it_are_understood(): void
    {
        foreach ([
            'i want to start in santander going to bantayan island what churches will be my stop',
            'Santander to Bantayan, what churches can I stop at?',
            'Gikan ko sa Santander paingon sa Bantayan, unsa nga simbahan ang mahunongan?',
            "I'm in Santander and heading to Bantayan Island",
        ] as $ask) {
            $trip = CebuRegion::journey($ask);

            $this->assertSame(['south', 'metro', 'north', 'bantayan'], $trip['regions'] ?? null, $ask);
        }
    }

    public function test_the_order_follows_the_direction_of_travel(): void
    {
        $trip = CebuRegion::journey('Going to Carcar from Bantayan, which churches can we stop at?');

        $this->assertSame(['bantayan', 'north', 'metro', 'south'], $trip['regions']);
    }

    public function test_one_island_group_is_not_on_the_way_to_the_other(): void
    {
        $trip = CebuRegion::journey('from Danao to Bantayan');

        $this->assertSame(['north', 'bantayan'], $trip['regions']);
    }

    public function test_a_question_about_one_part_is_not_a_trip(): void
    {
        $this->assertNull(CebuRegion::journey('churches in bantayan island'));
        $this->assertNull(CebuRegion::journey('from Carcar to Simala in Sibonga'));
        $this->assertNull(CebuRegion::journey('Tell me about churches from the Spanish era'));
    }
}

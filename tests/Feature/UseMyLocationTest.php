<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "Use my location" under the room filters: asks first in plain words; the position only filters this search. */
class UseMyLocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_filters_offer_use_my_location_with_a_plain_question_first(): void
    {
        foreach (['/', '/rooms'] as $page) {
            $this->get($page)->assertOk()
                ->assertSee('data-locate', false)
                ->assertSee('Use my location')
                ->assertSee('RSYNC only uses it for this search and does not save it.')
                ->assertSee('data-bounds="16.3,16.5,120.5,120.7"', false);
        }
    }

    public function test_searching_near_your_location_shows_a_way_to_stop(): void
    {
        $this->get('/rooms?near=your+location&near_lat=16.412&near_lng=120.596')->assertOk()
            ->assertSee('Showing rooms near your location')
            ->assertSee('Stop using my location')
            ->assertDontSee('data-locate-ask', false);
    }

    public function test_a_position_outside_baguio_is_ignored(): void
    {
        $this->get('/rooms?near=your+location&near_lat=14.599&near_lng=120.984')->assertOk()
            ->assertDontSee('Showing rooms near your location')
            ->assertSee('Use my location');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Intervention;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgendaWeekLayoutTest extends TestCase
{
    use RefreshDatabase;

    private function intervention(Client $client, string $day, string $start, string $end, int $minutes, string $id): Intervention
    {
        return Intervention::forUser(auth()->id())->create([
            'client_id' => $client->id, 'title' => 'Formation '.$id, 'scheduled_on' => $day,
            'starts_at' => $start, 'ends_at' => $end, 'duration_minutes' => $minutes,
            'status' => 'confirmed', 'is_billable' => true, 'source' => 'google_calendar', 'external_id' => $id,
        ]);
    }

    public function test_a_full_day_spans_its_real_duration_with_the_lunch_break_shown(): void
    {
        $this->signIn();
        $client = Client::forUser(auth()->id())->create(['name' => 'MEWO', 'hourly_rate_cents' => 5_000]);
        $this->intervention($client, '2026-12-09', '09:00', '17:00', 420, 'day');
        $this->intervention($client, '2026-12-10', '09:30', '12:15', 165, 'morning');

        $this->get(route('agenda.index', ['week' => '2026-12-09']))
            ->assertOk()
            ->assertSee('--offset: 0; --span: 480; --lane: 0; --lanes: 1;', false)
            ->assertSee('--pause-offset: 180; --pause-span: 60;', false)
            ->assertSee('7 h')
            ->assertSee('--offset: 30; --span: 165;', false);
    }

    public function test_overlapping_slots_share_the_day_column(): void
    {
        $this->signIn();
        $client = Client::forUser(auth()->id())->create(['name' => 'MEWO', 'hourly_rate_cents' => 5_000]);
        $this->intervention($client, '2026-12-09', '09:00', '12:00', 180, 'a');
        $this->intervention($client, '2026-12-09', '10:00', '11:00', 60, 'b');
        $this->intervention($client, '2026-12-09', '14:00', '15:00', 60, 'c');

        $this->get(route('agenda.index', ['week' => '2026-12-09']))
            ->assertSee('--span: 180; --lane: 0; --lanes: 2;', false)
            ->assertSee('--span: 60; --lane: 1; --lanes: 2;', false)
            ->assertSee('--span: 60; --lane: 0; --lanes: 1;', false);
    }

    public function test_the_grid_extends_to_the_end_of_a_late_slot(): void
    {
        $this->signIn();
        $client = Client::forUser(auth()->id())->create(['name' => 'MEWO', 'hourly_rate_cents' => 5_000]);
        $this->intervention($client, '2026-12-09', '18:00', '21:00', 180, 'late');

        $this->get(route('agenda.index', ['week' => '2026-12-09']))
            ->assertSee('data-start="20:00"', false)
            ->assertDontSee('data-start="21:00"', false);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Intervention;
use App\Services\InvoiceDraftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceDraftServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_builds_a_single_monthly_draft_without_double_billing(): void
    {
        $this->signIn();
        $client = Client::forUser(auth()->id())->create([
            'name' => 'Académie Demo',
            'hourly_rate_cents' => 5_000,
            'active' => true,
        ]);

        $this->createIntervention($client->id, '2026-10-07', 120);
        $this->createIntervention($client->id, '2026-10-08', 180, 'planned');
        $this->createIntervention($client->id, '2026-10-09', 60, 'confirmed', false);
        $this->createIntervention($client->id, '2026-11-02', 120);

        $service = app(InvoiceDraftService::class);
        $drafts = $service->createForMonth('2026-10', auth()->id());

        $this->assertCount(1, $drafts);
        $this->assertSame(10_000, $drafts->first()->total_cents);
        $this->assertCount(1, $drafts->first()->lines);

        $this->assertCount(0, $service->createForMonth('2026-10', auth()->id()));

        $this->createIntervention($client->id, '2026-10-28', 60);
        $updatedDraft = $service->createForMonth('2026-10', auth()->id())->first();

        $this->assertSame(15_000, $updatedDraft->total_cents);
        $this->assertCount(2, $updatedDraft->lines);
    }

    private function createIntervention(int $clientId, string $date, int $minutes, string $status = 'confirmed', bool $isBillable = true): Intervention
    {
        return Intervention::forUser(auth()->id())->create([
            'client_id' => $clientId,
            'title' => 'Formation',
            'scheduled_on' => $date,
            'starts_at' => '09:00',
            'ends_at' => '12:00',
            'duration_minutes' => $minutes,
            'status' => $status,
            'is_billable' => $isBillable,
            'source' => 'manual',
        ]);
    }
}

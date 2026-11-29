<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Intervention;
use App\Services\InvoiceDraftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InterventionLabellingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_client_can_require_a_module_reference_for_its_interventions(): void
    {
        $this->signIn();
        $client = Client::forUser(auth()->id())->create([
            'name' => 'MEWO',
            'calendar_name' => 'MEWO',
            'hourly_rate_cents' => 5_000,
            'module_reference_required' => true,
        ]);

        $this->post(route('interventions.store'), [
            'client_id' => $client->id,
            'group_name' => 'EADL',
            'title' => 'Architecture Hexagonale',
            'scheduled_on' => '2026-11-03',
            'starts_at' => '09:00',
            'ends_at' => '17:00',
            'status' => 'confirmed',
            'is_billable' => true,
        ])->assertSessionHasErrors('module_reference');

        $this->assertDatabaseCount('interventions', 0);
    }

    public function test_it_generates_calendar_and_billing_labels_and_keeps_the_billing_label_on_the_draft(): void
    {
        $this->signIn();
        $client = Client::forUser(auth()->id())->create([
            'name' => 'MEWO Formation',
            'calendar_name' => 'MEWO',
            'hourly_rate_cents' => 5_000,
            'module_reference_required' => true,
        ]);

        $intervention = Intervention::forUser(auth()->id())->create([
            'client_id' => $client->id,
            'group_name' => 'EADL',
            'module_reference' => 'BC01-UA03',
            'title' => 'Architecture Hexagonale',
            'scheduled_on' => '2026-11-03',
            'starts_at' => '09:00',
            'ends_at' => '17:00',
            'duration_minutes' => 480,
            'status' => 'confirmed',
            'is_billable' => true,
            'source' => 'manual',
        ])->load('client');

        $this->assertSame('MEWO - EADL - BC01-UA03 - Architecture Hexagonale', $intervention->calendar_label);
        $this->assertSame('03/11/2026 - MEWO - EADL - BC01-UA03 - Architecture Hexagonale', $intervention->billing_designation);

        $draft = app(InvoiceDraftService::class)->createForMonth('2026-11', auth()->id())->sole();

        $this->assertSame('03/11/2026 - MEWO - EADL - BC01-UA03 - Architecture Hexagonale', $draft->lines->sole()->description);
    }
}

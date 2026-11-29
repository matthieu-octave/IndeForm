<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceRegistryTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_invoice_registry_lists_all_drafts_and_applies_filters(): void
    {
        $this->signIn();
        $firstClient = Client::forUser(auth()->id())->create(['name' => 'Client Septembre', 'hourly_rate_cents' => 5_000]);
        $secondClient = Client::forUser(auth()->id())->create(['name' => 'Client Octobre', 'hourly_rate_cents' => 6_000]);

        Invoice::forUser(auth()->id())->create([
            'client_id' => $firstClient->id,
            'period' => '2026-09-01',
            'status' => 'draft',
            'subtotal_cents' => 100_000,
            'total_cents' => 100_000,
        ]);
        $octoberInvoice = Invoice::forUser(auth()->id())->create([
            'client_id' => $secondClient->id,
            'period' => '2026-10-01',
            'status' => 'draft',
            'subtotal_cents' => 200_000,
            'total_cents' => 200_000,
        ]);

        $this->get(route('invoices.index'))
            ->assertOk()
            ->assertSee('1 000,00 €')
            ->assertSee('2 000,00 €');

        $this->get(route('invoices.index', ['month' => '2026-10']))
            ->assertOk()
            ->assertDontSee('1 000,00 €')
            ->assertSee('2 000,00 €');

        $this->get(route('invoices.index', ['client' => $firstClient->id]))
            ->assertOk()
            ->assertSee('1 000,00 €')
            ->assertDontSee('2 000,00 €');

        $this->get(route('invoices.show', $octoberInvoice))
            ->assertOk()
            ->assertSee('Client Octobre')
            ->assertSee('2 000,00 €');
    }
}

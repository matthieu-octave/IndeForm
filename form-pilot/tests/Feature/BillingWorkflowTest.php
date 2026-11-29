<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\Client;
use App\Models\Intervention;
use App\Models\Invoice;
use App\Models\User;
use App\Services\InvoiceDraftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_sign_in_protects_company_data_and_logout_revokes_access(): void
    {
        $owner = User::factory()->create();
        $this->get(route('business.edit'))->assertRedirect(route('login'));
        $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'password'])->assertRedirect(route('business.edit'));
        $this->put(route('business.update'), ['name' => 'Formations', 'siret' => '12345678912345'])->assertSessionHas('success');
        $this->assertDatabaseHas('business_profiles', ['siret' => '12345678912345']);
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->get(route('invoices.index'))->assertRedirect(route('login'));
    }

    public function test_csv_and_external_invoice_follow_up_preserve_the_original_lines(): void
    {
        $this->signIn();
        $profile = BusinessProfile::forUser(auth()->id())->create(['name' => 'Émetteur historique']);
        $client = Client::forUser(auth()->id())->create(['name' => 'MEWO', 'hourly_rate_cents' => 5000]);
        $session = [
            'client_id' => $client->id, 'title' => 'Architecture', 'group_name' => 'EADL',
            'module_reference' => 'BC01-UA03', 'scheduled_on' => '2026-11-03',
            'starts_at' => '09:00', 'ends_at' => '10:30', 'location' => '=1+1',
            'duration_minutes' => 90, 'status' => 'confirmed', 'is_billable' => true,
        ];
        Intervention::forUser(auth()->id())->create($session);
        $service = app(InvoiceDraftService::class);
        $invoice = $service->createForMonth('2026-11', auth()->id())->sole();

        $this->post(route('invoices.issue', $invoice), ['number' => 'FAC-27', 'issued_on' => '2026-11-10'])->assertSessionHas('success');
        $profile->update(['name' => 'Émetteur nouveau']);
        $export = $this->get(route('invoices.export', $invoice))->assertDownload()->streamedContent();
        $this->assertStringContainsString('03/11/2026 - MEWO - EADL - BC01-UA03 - Architecture', $export);
        $this->assertStringContainsString(";'=1+1;90;50,00;75,00;", $export);
        $this->assertStringContainsString('Émetteur historique', $export);
        $this->assertStringNotContainsString('Émetteur nouveau', $export);

        Intervention::forUser(auth()->id())->create([...$session, 'scheduled_on' => '2026-11-04']);
        $second = $service->createForMonth('2026-11', auth()->id())->sole();
        $this->assertNotSame($invoice->id, $second->id);
        $this->assertSame(1, $invoice->lines()->count());
        $this->post(route('invoices.pay', $invoice), ['paid_on' => '2026-11-09'])->assertSessionHas('error');
        $this->post(route('invoices.pay', $invoice), ['paid_on' => '2026-11-11'])->assertSessionHas('success');
        $this->assertSame('paid', $invoice->refresh()->status);
        $this->delete(route('invoices.destroy', $invoice))->assertSessionHas('error');
        $this->assertSame(2, Invoice::count());
    }

    public function test_deleting_a_draft_releases_its_interventions_for_a_new_preparation(): void
    {
        $this->signIn();
        $client = Client::forUser(auth()->id())->create(['name' => 'MEWO', 'hourly_rate_cents' => 5000]);
        $intervention = Intervention::forUser(auth()->id())->create([
            'client_id' => $client->id, 'title' => 'Architecture', 'scheduled_on' => '2026-12-20',
            'starts_at' => '09:00', 'ends_at' => '10:00', 'duration_minutes' => 60,
            'status' => 'confirmed', 'is_billable' => true,
        ]);
        $service = app(InvoiceDraftService::class);
        $draft = $service->createForMonth('2026-12', auth()->id())->sole();
        $this->assertSame(1, $draft->lines()->count());

        $this->delete(route('invoices.destroy', $draft))
            ->assertRedirect(route('invoices.index', ['month' => '2026-12']))
            ->assertSessionHas('success');
        $this->assertModelMissing($draft);
        $this->assertDatabaseMissing('invoice_lines', ['intervention_id' => $intervention->id]);

        $again = $service->createForMonth('2026-12', auth()->id())->sole();
        $this->assertSame($intervention->id, $again->lines()->sole()->intervention_id);
    }
}

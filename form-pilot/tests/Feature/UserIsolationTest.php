<?php

namespace Tests\Feature;

use App\Models\BusinessProfile;
use App\Models\CalendarConflict;
use App\Models\CalendarConnection;
use App\Models\CalendarSyncRun;
use App\Models\Client;
use App\Models\Intervention;
use App\Models\Invoice;
use App\Models\User;
use App\Services\CalendarImportService;
use App\Services\InvoiceDraftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_account_sees_and_manages_only_its_own_business_data(): void
    {
        [$alice, $bob] = User::factory()->count(2)->create();
        $this->travelTo(now()->setDate(2026, 11, 15));
        $fixtures = [
            $alice->id => $this->businessData($alice, 'Formation Alpha'),
            $bob->id => $this->businessData($bob, 'Formation Bravo'),
        ];

        foreach ([[$alice, $bob], [$bob, $alice]] as [$own, $other]) {
            [$ownClient, $ownItem, $ownInvoice, $ownProfile] = $fixtures[$own->id];
            [$otherClient, $otherItem, $otherInvoice, $otherProfile] = $fixtures[$other->id];
            $this->actingAs($own);

            foreach (['clients.index', 'interventions.index', 'agenda.index', 'dashboard', 'invoices.index'] as $page) {
                $params = $page === 'agenda.index' ? ['week' => '2026-11-12'] : [];
                $this->get(route($page, $params))->assertOk()->assertSee($ownClient->name)->assertDontSee($otherClient->name);
            }
            $this->get(route('business.edit'))->assertOk()->assertSee($ownProfile->name)->assertDontSee($otherProfile->name);
            $this->get(route('clients.edit', $ownClient))->assertOk();
            $this->get(route('interventions.edit', $ownItem))->assertOk();
            $this->get(route('invoices.show', $ownInvoice))->assertOk();
            $response = $this->get(route('invoices.export', $ownInvoice))->assertOk();
            $this->assertStringContainsString($ownProfile->name, $response->streamedContent());
            $this->assertStringNotContainsString($otherProfile->name, $response->streamedContent());

            $this->get(route('clients.edit', $otherClient))->assertNotFound();
            $this->put(route('clients.update', $otherClient), [])->assertNotFound();
            $this->delete(route('clients.destroy', $otherClient))->assertNotFound();
            $this->get(route('interventions.edit', $otherItem))->assertNotFound();
            $this->put(route('interventions.update', $otherItem), [])->assertNotFound();
            $this->delete(route('interventions.destroy', $otherItem))->assertNotFound();
            $this->get(route('invoices.show', $otherInvoice))->assertNotFound();
            $this->get(route('invoices.export', $otherInvoice))->assertNotFound();
            $this->post(route('invoices.issue', $otherInvoice), [])->assertNotFound();
            $this->post(route('invoices.pay', $otherInvoice), [])->assertNotFound();
            $this->delete(route('invoices.destroy', $otherInvoice))->assertNotFound();
            $this->postJson(route('interventions.validate-pending'), ['intervention_ids' => [$otherItem->id]])
                ->assertUnprocessable()->assertJsonValidationErrors('intervention_ids.0');
            $this->getJson(route('invoices.index', ['client' => $otherClient->id]))
                ->assertUnprocessable()->assertJsonValidationErrors('client');

            $otherName = $otherProfile->fresh()->name;
            $this->put(route('business.update'), ['name' => $ownProfile->name.' confirmé'])->assertRedirect();
            $this->assertSame($ownProfile->name.' confirmé', $ownProfile->fresh()->name);
            $this->assertSame($otherName, $otherProfile->fresh()->name);
            $this->post(route('interventions.validate-pending'), ['intervention_ids' => [$ownItem->id]])->assertRedirect();
            $this->assertSame('confirmed', $ownItem->fresh()->status);

            // Both organisations may use their own identical external invoice number.
            $this->post(route('invoices.issue', $ownInvoice), ['number' => '2026-001', 'issued_on' => '2026-11-15'])
                ->assertSessionHas('success');
        }

        $this->assertSame(2, Invoice::where('number', '2026-001')->count());
    }

    public function test_calendar_data_and_event_matching_are_owned_by_the_account(): void
    {
        [$alice, $bob] = User::factory()->count(2)->create();
        [$aliceClient, $aliceItem] = $this->businessData($alice, 'Alpha uniquement');
        [$bobClient] = $this->businessData($bob, 'Bravo uniquement');

        foreach ([[$alice, 'alpha@example.test'], [$bob, 'bravo@example.test']] as [$user, $email]) {
            CalendarConnection::forUser($user->id)->create([
                'provider' => 'google_calendar', 'account_key' => 'shared-calendar', 'email' => $email,
                'access_token' => 'test-token', 'refresh_token' => 'test-refresh', 'auto_import' => false,
            ]);
            CalendarSyncRun::forUser($user->id)->create([
                'provider' => 'google_calendar', 'status' => 'complete', 'from' => '2026-11-01', 'to' => '2026-11-30',
                'publishes' => false,
                'entries' => [['label' => 'Historique '.$email, 'outcome' => 'pulled', 'date' => '2026-11-12', 'intervention' => null, 'http_status' => null]],
            ]);
        }

        $conflict = CalendarConflict::create([
            'intervention_id' => $aliceItem->id, 'provider' => 'google_calendar',
            'calendar_key' => 'fixture', 'reason' => 'changed', 'event' => ['version' => 'change'],
        ]);
        $this->actingAs($bob);
        $this->get(route('connections'))->assertOk()
            ->assertSee('bravo@example.test')->assertDontSee('alpha@example.test')->assertDontSee($aliceItem->title)
            ->assertViewHas('runs', fn ($runs) => $runs->total() === 1 && $runs->first()->user_id === $bob->id);
        $this->post(route('connections.conflicts.resolve', $conflict), ['choice' => 'local'])->assertNotFound();
        $this->put(route('connections.google.settings'), ['auto_import' => true])->assertSessionHas('success');
        $this->assertFalse(CalendarConnection::forUser($alice->id)->sole()->auto_import);
        $this->assertTrue(CalendarConnection::forUser($bob->id)->sole()->auto_import);
        $this->delete(route('connections.google.disconnect'))->assertSessionHas('success');
        $this->assertCount(1, CalendarConnection::forUser($alice->id)->get());
        $this->assertCount(0, CalendarConnection::forUser($bob->id)->get());

        $event = [
            'external_id' => 'same-event', 'title' => $aliceClient->name.' - Groupe - Module',
            'starts_at' => '2026-11-12 09:00:00', 'ends_at' => '2026-11-12 10:00:00',
        ];
        $import = app(CalendarImportService::class);
        $this->assertNull($import->import('google_calendar', $event, $bob->id));
        $this->assertSame($aliceClient->id, $import->import('google_calendar', $event, $alice->id)->client_id);
        $this->assertSame($bobClient->id, $import->import(
            'google_calendar', [...$event, 'title' => $bobClient->name.' - Groupe - Module'], $bob->id,
        )->client_id);
    }

    private function businessData(User $owner, string $name): array
    {
        $client = Client::forUser($owner->id)->create(['name' => $name, 'hourly_rate_cents' => 5000]);
        $profile = BusinessProfile::forUser($owner->id)->create(['name' => 'Entreprise '.$name]);
        $attributes = [
            'client_id' => $client->id, 'group_name' => 'Promo', 'title' => 'Cours '.$name,
            'scheduled_on' => '2026-11-12', 'starts_at' => '09:00', 'ends_at' => '10:00',
            'duration_minutes' => 60, 'is_billable' => true,
        ];

        Intervention::forUser($owner->id)->create([...$attributes, 'status' => 'confirmed']);
        $invoice = app(InvoiceDraftService::class)->createForMonth('2026-11', $owner->id)->sole();
        $pending = Intervention::forUser($owner->id)->create([...$attributes, 'title' => 'À valider '.$name, 'status' => 'pending_validation']);

        return [$client, $pending, $invoice, $profile];
    }
}

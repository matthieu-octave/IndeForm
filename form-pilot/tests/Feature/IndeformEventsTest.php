<?php

namespace Tests\Feature;

use App\Console\Commands\ReadIndeformEvents;
use App\Models\BusinessProfile;
use App\Models\CalendarConflict;
use App\Models\CalendarConnection;
use App\Models\Client;
use App\Models\Intervention;
use App\Models\Invoice;
use App\Models\User;
use App\Services\InvoiceDraftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Journal d'événements du Compte : un compte supprimé dans la console est effacé de Form'Pilot. */
class IndeformEventsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://compte.test';

    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'indeform.auth_mode' => 'indeform',
            'indeform.url' => self::URL,
            'indeform.client_id' => 'client-pilot',
            'indeform.client_secret' => 'secret',
        ]);
    }

    private function fakeEvents(array $events, int $status = 200): void
    {
        Http::fake(function ($request) use ($events, $status) {
            $this->requests[] = $request;

            return match (true) {
                $request->url() === self::URL.'/oauth/token' => Http::response(['access_token' => 'machine', 'expires_in' => 3600]),
                str_starts_with($request->url(), self::URL.'/api/v1/events') => Http::response(
                    ['events' => $events, 'next_cursor' => $events ? end($events)['id'] : 0, 'has_more' => false], $status),
                default => Http::response('inconnu', 404),
            };
        });
    }

    private function deleted(int $id, string $uuid): array
    {
        return ['id' => $id, 'type' => 'workspace.deleted', 'subject' => 'ws', 'payload' => ['workspace' => 'ws', 'user' => $uuid], 'at' => now()->toIso8601String()];
    }

    /** @return array{0: User, 1: Intervention} */
    private function userWithData(string $uuid, string $email): array
    {
        $user = User::factory()->create(['uuid' => $uuid, 'email' => $email]);
        $client = Client::forUser($user->id)->create(['name' => 'Organisme '.$email, 'hourly_rate_cents' => 5000]);
        BusinessProfile::forUser($user->id)->create(['name' => 'Entreprise '.$email]);
        CalendarConnection::forUser($user->id)->create([
            'provider' => 'google_calendar', 'account_key' => 'cal-'.$email, 'email' => $email,
            'access_token' => 't', 'refresh_token' => 'r', 'auto_import' => false,
        ]);
        $intervention = Intervention::forUser($user->id)->create([
            'client_id' => $client->id, 'group_name' => 'Promo', 'title' => 'Cours '.$email,
            'scheduled_on' => '2026-11-12', 'starts_at' => '09:00', 'ends_at' => '10:00',
            'duration_minutes' => 60, 'is_billable' => true, 'status' => 'confirmed',
        ]);
        app(InvoiceDraftService::class)->createForMonth('2026-11', $user->id);
        CalendarConflict::create(['intervention_id' => $intervention->id, 'provider' => 'google_calendar', 'calendar_key' => 'k', 'reason' => 'changed']);

        return [$user, $intervention];
    }

    public function test_deleted_account_is_purged_and_others_are_kept(): void
    {
        [$gone] = $this->userWithData('0193aaaa-0000-7000-8000-00000000000a', 'testeur@example.test');
        [$kept, $keptIntervention] = $this->userWithData('0193aaaa-0000-7000-8000-00000000000b', 'garde@example.test');
        $this->fakeEvents([$this->deleted(7, $gone->uuid)]);

        $this->artisan('formpilot:lire-journal-compte')->assertSuccessful();

        $this->assertNull(User::find($gone->id));
        foreach (['clients', 'interventions', 'invoices', 'invoice_lines', 'business_profiles', 'calendar_connections'] as $table) {
            $this->assertSame(0, DB::table($table)->where('user_id', $gone->id)->count(), $table);
        }
        $this->assertSame(1, CalendarConflict::count());
        $this->assertSame(1, Invoice::count(), 'la préparation de facture de l’autre compte reste');
        $this->assertNotNull(Intervention::find($keptIntervention->id));
        $this->assertNotNull(User::find($kept->id));
        $this->assertSame(7, Cache::get(ReadIndeformEvents::CURSOR_KEY));

        // Relire le même événement ne fait rien.
        $this->artisan('formpilot:lire-journal-compte')->assertSuccessful();
        $this->assertNotNull(User::find($kept->id));
    }

    public function test_account_with_issued_invoices_is_kept(): void
    {
        [$user] = $this->userWithData('0193aaaa-0000-7000-8000-00000000000c', 'facture@example.test');
        $this->assertSame(1, Invoice::where('user_id', $user->id)->update(['status' => 'issued', 'number' => 'F-2026-001']));
        $this->fakeEvents([$this->deleted(3, $user->uuid)]);

        $this->artisan('formpilot:lire-journal-compte')->assertSuccessful();

        $this->assertNotNull(User::find($user->id));
        $this->assertSame(3, Cache::get(ReadIndeformEvents::CURSOR_KEY), 'l’événement est quand même consommé');
    }

    public function test_cursor_is_sent_and_kept_when_compte_is_unreachable(): void
    {
        Cache::forever(ReadIndeformEvents::CURSOR_KEY, 42);
        $this->fakeEvents([], 500);

        $this->artisan('formpilot:lire-journal-compte')->assertFailed();

        $this->assertSame(42, Cache::get(ReadIndeformEvents::CURSOR_KEY));
        $call = collect($this->requests)->first(fn ($r) => str_contains($r->url(), '/api/v1/events'));
        $this->assertStringContainsString('after=42', $call->url());
        $this->assertSame('Bearer machine', $call->header('Authorization')[0]);
    }

    public function test_nothing_happens_in_local_mode(): void
    {
        config(['indeform.auth_mode' => 'local']);
        Http::fake();

        $this->artisan('formpilot:lire-journal-compte')->assertSuccessful();
        Http::assertNothingSent();
    }
}

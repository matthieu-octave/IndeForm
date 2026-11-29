<?php

namespace Tests\Feature;

use App\Models\CalendarConnection;
use App\Services\CalendarSyncService;
use App\Services\GoogleCalendarOAuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class GoogleCalendarConnectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();

        config([
            'services.google_calendar.client_id' => 'test-client-id.apps.googleusercontent.com',
            'services.google_calendar.client_secret' => 'test-client-secret',
            'services.google_calendar.redirect_uri' => 'http://127.0.0.1:8000/connexions/google/callback',
            'services.google_calendar.calendar_id' => 'primary',
        ]);
    }

    public function test_google_authorization_redirect_uses_a_csrf_state_and_calendar_events_scope(): void
    {
        $response = $this->get(route('connections.google.redirect'));

        $response->assertRedirectContains('https://accounts.google.com/o/oauth2/v2/auth');
        $response->assertSessionHas('google_oauth_state');
        $response->assertRedirectContains('calendar.events');
        $response->assertRedirectContains('access_type=offline');
    }

    public function test_the_connection_page_exposes_the_google_setup_status(): void
    {
        $this->get(route('connections'))
            ->assertOk()
            ->assertSee('Prêt à connecter')
            ->assertSee(route('connections.google.redirect'), false);
    }

    public function test_a_connected_google_calendar_can_be_synchronized_from_the_connections_screen(): void
    {
        CalendarConnection::forUser(auth()->id())->create([
            'provider' => 'google_calendar',
            'calendar_id' => 'primary',
            'access_token' => 'encrypted-access-token',
            'refresh_token' => 'encrypted-refresh-token',
            'token_expires_at' => now()->addHour(),
        ]);

        $this->mock(CalendarSyncService::class, function (MockInterface $mock) {
            $mock->shouldReceive('sync')
                ->once()
                ->andReturn(['pulled' => 2, 'updated' => 1, 'pushed' => 0, 'conflicts' => 0, 'errors' => 0]);
        });

        $this->post(route('connections.google.sync'), [
            'from' => '2026-11-01',
            'to' => '2026-11-30',
        ])->assertRedirect(route('connections'))
            ->assertSessionHas('success', '2 import(s), 1 mise(s) à jour, 0 publication(s), 0 conflit(s), 0 erreur(s).');
    }

    public function test_the_oauth_service_builds_a_url_without_contacting_google(): void
    {
        $url = app(GoogleCalendarOAuthService::class)->authorizationUrl('state-for-test');

        $this->assertStringContainsString('state=state-for-test', $url);
        $this->assertStringContainsString('redirect_uri=http%3A%2F%2F127.0.0.1%3A8000%2Fconnexions%2Fgoogle%2Fcallback', $url);
    }
}

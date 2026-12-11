<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Connexion unique par le Compte Indé'Form (AUTH_MODE=indeform). */
class IndeformLoginTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://compte.test';

    private const UUID = '0193aaaa-0000-7000-8000-000000000001';

    private array $token = [];

    private array $meResponse = [];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'indeform.auth_mode' => 'indeform',
            'indeform.url' => self::URL,
            'indeform.client_id' => 'client-pilot',
            'indeform.client_secret' => 'secret',
            'indeform.redirect_uri' => 'http://localhost/auth/indeform/callback',
        ]);
    }

    private function me(array $overrides = [], string $status = 'active'): array
    {
        return array_replace_recursive([
            'user' => ['uuid' => self::UUID, 'name' => 'Camille Formatrice', 'email' => 'camille@example.test', 'email_verified' => true],
            'workspace' => ['uuid' => '0193bbbb-0000-7000-8000-000000000001', 'name' => 'Camille', 'legal_name' => null, 'siret' => null, 'role' => 'owner'],
            'modules' => [
                ['code' => 'pilot', 'name' => 'Form’Pilot', 'status' => $status, 'ends_at' => null, 'url' => 'https://pilot.test'],
            ],
            'account_url' => self::URL.'/compte',
        ], $overrides);
    }

    private function fakeCompte(array $me, int $meStatus = 200): void
    {
        $this->token = [['access_token' => 'acces-1', 'refresh_token' => 'rafraichissement-1', 'expires_in' => 3600], 200];
        $this->meResponse = [$me, $meStatus];
        Http::fake(function ($request) {
            return match (true) {
                $request->url() === self::URL.'/oauth/token' => Http::response(...$this->token),
                $request->url() === self::URL.'/api/v1/me' => Http::response(...$this->meResponse),
                default => Http::response('inconnu', 404),
            };
        });
    }

    private function startLogin(): string
    {
        $response = $this->get('/connexion');
        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith(self::URL.'/oauth/authorize?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame('client-pilot', $query['client_id']);

        return $query['state'];
    }

    private function login(): void
    {
        $this->get('/auth/indeform/callback?code=abc&state='.$this->startLogin());
    }

    public function test_invited_colleague_gets_an_empty_account_on_first_login(): void
    {
        $owner = User::factory()->create(['email' => 'matthieu@example.test']);
        $owner->forceFill(['uuid' => '0193aaaa-0000-7000-8000-00000000000f'])->save();
        Client::forUser($owner->id)->create(['name' => 'Organisme du propriétaire']);

        $this->fakeCompte($this->me());
        $this->get('/auth/indeform/callback?code=abc&state='.$this->startLogin())->assertRedirect(route('dashboard'));

        $user = User::firstWhere('uuid', self::UUID);
        $this->assertNotNull($user);
        $this->assertAuthenticatedAs($user);
        $this->assertSame('acces-1', $user->indeform_access_token);
        $this->assertNotSame('acces-1', $user->getRawOriginal('indeform_access_token'), 'jeton chiffré en base');
        Http::assertSent(fn ($request) => $request->url() === self::URL.'/oauth/token' && $request['code_verifier'] !== null && $request['client_secret'] === 'secret');

        $this->get(route('clients.index'))->assertOk()->assertDontSee('Organisme du propriétaire');
    }

    public function test_linked_account_keeps_its_data(): void
    {
        $user = User::factory()->create(['email' => 'ancienne@example.test']);
        $user->forceFill(['uuid' => self::UUID])->save();
        Client::forUser($user->id)->create(['name' => 'Mon organisme']);

        $this->fakeCompte($this->me());
        $this->login();

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::count());
        $this->assertSame('camille@example.test', $user->fresh()->email);
        $this->get(route('clients.index'))->assertOk()->assertSee('Mon organisme');
    }

    public function test_unlinked_local_account_with_same_email_is_never_matched(): void
    {
        $local = User::factory()->create(['email' => 'camille@example.test']);
        Client::forUser($local->id)->create(['name' => 'Données locales']);

        $this->fakeCompte($this->me());
        $this->get('/auth/indeform/callback?code=abc&state='.$this->startLogin())->assertOk()->assertSee('Compte à relier');

        $this->assertGuest();
        $this->assertSame(1, User::count());
        $this->assertNull($local->fresh()->uuid);

        $this->artisan('formpilot:relier-compte', ['email' => 'camille@example.test', 'uuid' => self::UUID])->assertSuccessful();
        $this->login();
        $this->assertAuthenticatedAs($local);
        $this->get(route('clients.index'))->assertSee('Données locales');
    }

    public function test_account_linked_to_another_indeform_account_is_not_duplicated(): void
    {
        // Compte relié à un premier compte Indé'Form, puis connexion avec un second compte Indé'Form de même adresse.
        $linked = User::factory()->create(['email' => 'camille@example.test']);
        $linked->forceFill(['uuid' => '0193aaaa-0000-7000-8000-00000000000f'])->save();
        Client::forUser($linked->id)->create(['name' => 'Mes données']);

        $this->fakeCompte($this->me());
        $this->get('/auth/indeform/callback?code=abc&state='.$this->startLogin())->assertOk()->assertSee('Compte à relier');

        $this->assertGuest();
        $this->assertSame(1, User::count());
        $this->assertSame('camille@example.test', $linked->fresh()->email);
    }

    public function test_email_change_never_renames_another_account(): void
    {
        $user = User::factory()->create(['email' => 'ancienne@example.test']);
        $user->forceFill(['uuid' => self::UUID])->save();
        $other = User::factory()->create(['email' => 'camille@example.test']);
        $other->forceFill(['uuid' => '0193aaaa-0000-7000-8000-00000000000f'])->save();

        $this->fakeCompte($this->me());
        $this->login();

        $this->assertAuthenticatedAs($user);
        $this->assertSame('ancienne@example.test', $user->fresh()->email);
        $this->assertSame('camille@example.test', $other->fresh()->email);
    }

    public function test_link_command_refuses_an_uuid_already_used(): void
    {
        User::factory()->create()->forceFill(['uuid' => self::UUID])->save();
        User::factory()->create(['email' => 'autre@example.test']);

        $this->artisan('formpilot:relier-compte', ['email' => 'autre@example.test', 'uuid' => self::UUID])->assertFailed();
        $this->artisan('formpilot:relier-compte', ['email' => 'autre@example.test', 'uuid' => 'pas-un-uuid'])->assertFailed();
    }

    public function test_wrong_state_is_refused(): void
    {
        $this->fakeCompte($this->me());
        $this->startLogin();

        $this->get('/auth/indeform/callback?code=abc&state=faux')->assertRedirect('/connexion');
        $this->assertGuest();
        $this->get('/connexion')->assertOk()->assertSee('Se connecter avec mon compte Indé’Form');
        Http::assertNothingSent();
    }

    public function test_inactive_module_shows_information_page(): void
    {
        $this->fakeCompte($this->me([], 'none'));
        $this->get('/auth/indeform/callback?code=abc&state='.$this->startLogin())->assertRedirect(route('indeform.unavailable'));

        $this->get('/')->assertRedirect(route('indeform.unavailable'));
        $this->get(route('indeform.unavailable'))->assertOk()->assertSee('n’est pas activé');
    }

    public function test_grace_is_read_only(): void
    {
        $this->fakeCompte($this->me([], 'grace'));
        $this->login();

        $this->get(route('clients.index'))->assertOk();
        $this->from(route('clients.index'))->post(route('clients.store'), ['name' => 'Nouveau'])
            ->assertRedirect(route('clients.index'))->assertSessionHas('error');
        $this->assertSame(0, Client::count());
    }

    public function test_revoked_session_logs_out_at_next_check(): void
    {
        $this->fakeCompte($this->me());
        $this->login();
        $this->get('/')->assertOk();

        $this->meResponse = [['error' => 'unauthenticated'], 401];
        $this->token = [['error' => 'invalid_grant'], 400];

        $this->travel(10)->minutes();
        $this->get('/')->assertOk();

        $this->travel(6)->minutes();
        $this->get('/')->assertRedirect('/connexion');
        $this->assertGuest();
        $this->assertNull(User::first()->indeform_refresh_token);
    }

    public function test_unreachable_compte_keeps_the_session(): void
    {
        $this->fakeCompte($this->me());
        $this->login();

        $this->meResponse = ['panne', 503];
        $this->token = ['panne', 503];
        $this->travel(16)->minutes();

        $this->get('/')->assertOk();
        $this->assertAuthenticated();
    }

    public function test_logout_goes_through_the_compte(): void
    {
        $this->fakeCompte($this->me());
        $this->login();

        $this->post('/deconnexion')->assertRedirect(self::URL.'/deconnexion?retour='.urlencode(preg_replace('#^https?://#', '', url('/'))));
        $this->assertGuest();
        $this->assertNull(User::first()->indeform_access_token);
    }

    public function test_password_login_is_removed(): void
    {
        $this->post('/connexion', ['email' => 'a@example.test', 'password' => 'x'])->assertNotFound();
    }

    public function test_unverified_email_is_refused(): void
    {
        $this->fakeCompte($this->me(['user' => ['email_verified' => false]]));
        $this->get('/auth/indeform/callback?code=abc&state='.$this->startLogin())->assertOk()->assertSee('Adresse e-mail à confirmer');
        $this->assertGuest();
    }

    public function test_local_mode_has_no_sso_routes(): void
    {
        config(['indeform.auth_mode' => 'local']);
        $this->get('/auth/indeform/callback?code=abc&state=x')->assertNotFound();
        $this->get('/connexion')->assertOk()->assertSee('Mot de passe');
    }

    public function test_server_calls_use_the_internal_address_and_the_browser_the_public_one(): void
    {
        config(['indeform.internal_url' => 'http://compte.interne']);
        Http::fake(fn ($request) => match ($request->url()) {
            'http://compte.interne/oauth/token' => Http::response(['access_token' => 'acces-1', 'refresh_token' => 'r-1', 'expires_in' => 3600]),
            'http://compte.interne/api/v1/me' => Http::response($this->me()),
            default => Http::response('inconnu', 404),
        });

        $this->login(); // l'autorisation part bien vers l'adresse publique (vérifié dans startLogin)

        $this->assertAuthenticated();
        Http::assertSent(fn ($request) => $request->url() === 'http://compte.interne/oauth/token');
        Http::assertNotSent(fn ($request) => str_starts_with($request->url(), self::URL));
    }
}

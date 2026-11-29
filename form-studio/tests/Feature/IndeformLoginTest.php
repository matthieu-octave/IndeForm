<?php

namespace Tests\Feature;

use App\Models\CourseModule;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Connexion unique par le Compte Indé'Form (AUTH_MODE=indeform). */
class IndeformLoginTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://compte.test';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'indeform.auth_mode' => 'indeform',
            'indeform.url' => self::URL,
            'indeform.client_id' => 'client-studio',
            'indeform.client_secret' => 'secret',
            'indeform.redirect_uri' => 'http://localhost/auth/indeform/callback',
        ]);
    }

    private function me(array $overrides = [], string $status = 'active'): array
    {
        return array_replace_recursive([
            'user' => ['uuid' => '0193aaaa-0000-7000-8000-000000000001', 'name' => 'Matthieu Octave', 'email' => 'matthieu@example.test', 'email_verified' => true],
            'workspace' => ['uuid' => '0193bbbb-0000-7000-8000-000000000001', 'name' => 'MOWD', 'legal_name' => null, 'siret' => null, 'role' => 'owner'],
            'modules' => [
                ['code' => 'pilot', 'name' => 'Form’Pilot', 'status' => 'active', 'ends_at' => null, 'url' => 'https://pilot.test'],
                ['code' => 'studio', 'name' => 'Form’Studio', 'status' => $status, 'ends_at' => null, 'url' => 'https://studio.test'],
            ],
            'account_url' => self::URL.'/compte',
        ], $overrides);
    }

    /** Réponses simulées du Compte, modifiables en cours de test. */
    private array $token = [];

    private array $meResponse = [];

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

    /** Démarre la connexion et renvoie le state mis en session. */
    private function startLogin(): string
    {
        $response = $this->get('/connexion');
        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith(self::URL.'/oauth/authorize?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame('client-studio', $query['client_id']);

        return $query['state'];
    }

    public function test_login_creates_unknown_account_on_the_fly(): void
    {
        $this->fakeCompte($this->me());
        $state = $this->startLogin();

        $this->get('/auth/indeform/callback?code=abc&state='.$state)->assertRedirect(route('modules.index'));

        $user = User::firstWhere('uuid', '0193aaaa-0000-7000-8000-000000000001');
        $this->assertNotNull($user);
        $this->assertAuthenticatedAs($user);
        $this->assertSame('0193bbbb-0000-7000-8000-000000000001', $user->workspace->uuid);
        $this->assertSame('acces-1', $user->indeform_access_token);
        $this->assertNotSame('acces-1', $user->getRawOriginal('indeform_access_token'), 'jeton chiffré en base');
        Http::assertSent(fn ($request) => $request->url() === self::URL.'/oauth/token' && $request['code_verifier'] !== null && $request['client_secret'] === 'secret');
        $this->get('/modules')->assertOk();
    }

    public function test_existing_account_is_matched_by_uuid_and_keeps_its_data(): void
    {
        $workspace = Workspace::create(['name' => 'Ancien nom']);
        $workspace->forceFill(['uuid' => '0193bbbb-0000-7000-8000-000000000001'])->save();
        $user = User::create(['name' => 'Ancien', 'email' => 'ancien@example.test', 'password' => 'un-mot-de-passe-long', 'workspace_id' => $workspace->id]);
        $user->forceFill(['uuid' => '0193aaaa-0000-7000-8000-000000000001'])->save();
        CourseModule::withoutGlobalScopes()->forceCreate(['title' => 'Mon module', 'workspace_id' => $workspace->id]);

        $this->fakeCompte($this->me());
        $this->get('/auth/indeform/callback?code=abc&state='.$this->startLogin());

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::count());
        $this->assertSame('matthieu@example.test', $user->fresh()->email);
        $this->assertSame('MOWD', $workspace->fresh()->name);
        $this->get('/modules')->assertSee('Mon module');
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

        $this->get('/modules')->assertRedirect(route('indeform.unavailable'));
        $this->get(route('indeform.unavailable'))->assertOk()->assertSee('n’est pas activé');
    }

    public function test_grace_is_read_only(): void
    {
        $this->fakeCompte($this->me([], 'grace'));
        $this->get('/auth/indeform/callback?code=abc&state='.$this->startLogin());

        $this->get('/modules')->assertOk()->assertSee('abonnement Form’Studio est terminé');
        $this->get('/compte/export')->assertOk();
        $this->post('/modules', ['title' => 'Nouveau'])->assertSessionHasErrors('grace');
        $this->assertSame(0, CourseModule::withoutGlobalScopes()->count());
    }

    public function test_revoked_session_logs_out_at_next_check(): void
    {
        $this->fakeCompte($this->me());
        $this->get('/auth/indeform/callback?code=abc&state='.$this->startLogin());
        $this->get('/modules')->assertOk();

        // Déconnexion sur le Compte : jetons révoqués.
        $this->meResponse = [['error' => 'unauthenticated'], 401];
        $this->token = [['error' => 'invalid_grant'], 400];

        $this->travel(10)->minutes();
        $this->get('/modules')->assertOk(); // pas encore revérifié

        $this->travel(6)->minutes();
        $this->get('/modules')->assertRedirect('/connexion');
        $this->assertGuest();
        $this->assertNull(User::first()->indeform_refresh_token);
    }

    public function test_rights_change_is_seen_at_next_check(): void
    {
        $this->fakeCompte($this->me());
        $this->get('/auth/indeform/callback?code=abc&state='.$this->startLogin());

        $this->meResponse = [$this->me(['user' => ['name' => 'Nouveau Nom']], 'suspended'), 200];
        $this->travel(16)->minutes();

        $this->get('/modules')->assertRedirect(route('indeform.unavailable'));
        $this->assertSame('Nouveau Nom', User::first()->name);
    }

    public function test_unreachable_compte_keeps_the_session(): void
    {
        $this->fakeCompte($this->me());
        $this->get('/auth/indeform/callback?code=abc&state='.$this->startLogin());

        $this->meResponse = ['panne', 503];
        $this->token = ['panne', 503];
        $this->travel(16)->minutes();

        $this->get('/modules')->assertOk();
        $this->assertAuthenticated();
    }

    public function test_expired_token_is_refreshed(): void
    {
        $this->fakeCompte($this->me());
        $this->get('/auth/indeform/callback?code=abc&state='.$this->startLogin());

        $this->token = [['access_token' => 'acces-2', 'refresh_token' => 'rafraichissement-2', 'expires_in' => 3600], 200];
        $this->travel(61)->minutes();
        $this->get('/modules'); // garde la session vivante (durée de session : 2 h sans activité)
        $this->travel(61)->minutes();

        $this->get('/modules')->assertOk();
        $user = User::first();
        $this->assertSame('acces-2', $user->indeform_access_token);
        $this->assertSame('rafraichissement-2', $user->indeform_refresh_token);
        Http::assertSent(fn ($request) => $request->url() === self::URL.'/oauth/token' && $request['grant_type'] === 'refresh_token' && $request['refresh_token'] === 'rafraichissement-1');
    }

    public function test_logout_goes_through_the_compte(): void
    {
        $this->fakeCompte($this->me());
        $this->get('/auth/indeform/callback?code=abc&state='.$this->startLogin());

        $this->post('/deconnexion')->assertRedirect(self::URL.'/deconnexion?retour='.urlencode('http://localhost'));
        $this->assertGuest();
        $this->assertNull(User::first()->indeform_access_token);
    }

    public function test_local_account_screens_are_removed(): void
    {
        foreach (['/inscription', '/mot-de-passe-oublie'] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post('/connexion', ['email' => 'a@example.test', 'password' => 'x'])->assertNotFound();

        $this->fakeCompte($this->me());
        $this->get('/auth/indeform/callback?code=abc&state='.$this->startLogin());
        $this->get('/compte')->assertOk()->assertSee('Gérer mon compte Indé’Form')->assertDontSee('Changer le mot de passe');
        $this->put('/compte/mot-de-passe', [])->assertNotFound();
    }

    public function test_studio_data_can_be_deleted_without_password(): void
    {
        $this->fakeCompte($this->me());
        $this->get('/auth/indeform/callback?code=abc&state='.$this->startLogin());

        $this->delete('/compte', ['confirm' => '1'])->assertRedirect(self::URL.'/compte');
        $this->assertSame(0, User::count());
        $this->assertSame(0, Workspace::count());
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
}

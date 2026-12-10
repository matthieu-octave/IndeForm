<?php

namespace Tests\Feature;

use App\Models\Module;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceModule;
use App\Support\Entitlements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Tests\TestCase;

/** Connexion unique des modules : Passport, PKCE, /api/v1/me, déconnexion globale (lot B). */
class OAuthTest extends TestCase
{
    use RefreshDatabase;

    private const REDIRECT = 'https://studio-indeform.mowd.fr/auth/indeform/callback';

    protected function setUp(): void
    {
        parent::setUp();
        if (! file_exists(storage_path('oauth-private.key'))) {
            Artisan::call('passport:keys', ['--force' => true]);
        }
    }

    /** Client du module Studio, comme le crée « compte:client-oauth studio ». */
    private function studioClient(): array
    {
        Artisan::call('compte:client-oauth', ['module' => 'studio']);
        $output = Artisan::output();
        preg_match('/INDEFORM_CLIENT_ID=(\S+)/', $output, $id);
        preg_match('/INDEFORM_CLIENT_SECRET=(\S+)/', $output, $secret);

        return [$id[1], $secret[1]];
    }

    /** Déroulé complet côté module : autorisation, échange du code. Renvoie les jetons. */
    private function login(User $user, string $clientId, string $secret): array
    {
        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $response = $this->actingAs($user)->get('/oauth/authorize?'.http_build_query([
            'client_id' => $clientId, 'redirect_uri' => self::REDIRECT, 'response_type' => 'code',
            'scope' => 'profile', 'state' => 'etat-123', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256',
        ]));
        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith(self::REDIRECT.'?', $location, 'pas d’écran de consentement pour un module');
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('etat-123', $query['state']);

        $tokens = $this->post('/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => $clientId, 'client_secret' => $secret,
            'redirect_uri' => self::REDIRECT, 'code' => $query['code'], 'code_verifier' => $verifier,
        ])->assertOk()->json();
        $this->assertArrayHasKey('refresh_token', $tokens);
        $this->assertEqualsWithDelta(3600, $tokens['expires_in'], 5);
        $this->app['auth']->forgetGuards();

        return $tokens;
    }

    private function me(string $token)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson('/api/v1/me');
    }

    public function test_full_single_sign_on_flow(): void
    {
        [$id, $secret] = $this->studioClient();
        $user = User::factory()->create(['name' => 'Matthieu Octave', 'account_type' => 'internal']);
        Entitlements::grant($user->currentWorkspace, 'studio', 'trial', 'trial', now()->addMonth());

        $tokens = $this->login($user, $id, $secret);

        $this->me($tokens['access_token'])->assertOk()
            ->assertJsonPath('user.uuid', $user->uuid)
            ->assertJsonPath('user.email_verified', true)
            ->assertJsonPath('workspace.uuid', $user->currentWorkspace->uuid)
            ->assertJsonPath('workspace.role', 'owner')
            ->assertJsonPath('modules.0.code', 'pilot')
            ->assertJsonPath('modules.0.status', 'none')
            ->assertJsonPath('modules.1.code', 'studio')
            ->assertJsonPath('modules.1.status', 'trial')
            ->assertJsonPath('account_url', route('account.show'))
            ->assertJsonMissingPath('user.id');
    }

    public function test_refresh_token_is_rotated(): void
    {
        [$id, $secret] = $this->studioClient();
        $user = User::factory()->create();
        $tokens = $this->login($user, $id, $secret);

        $new = $this->post('/oauth/token', [
            'grant_type' => 'refresh_token', 'client_id' => $id, 'client_secret' => $secret,
            'refresh_token' => $tokens['refresh_token'], 'scope' => 'profile',
        ])->assertOk()->json();
        $this->assertNotSame($tokens['refresh_token'], $new['refresh_token']);

        // L'ancien jeton de rafraîchissement ne resert pas.
        $this->post('/oauth/token', [
            'grant_type' => 'refresh_token', 'client_id' => $id, 'client_secret' => $secret,
            'refresh_token' => $tokens['refresh_token'],
        ])->assertStatus(400);
    }

    public function test_pkce_is_checked(): void
    {
        [$id, $secret] = $this->studioClient();
        $user = User::factory()->create();
        $challenge = rtrim(strtr(base64_encode(hash('sha256', 'bon-verificateur-'.str_repeat('x', 50), true)), '+/', '-_'), '=');

        $location = $this->actingAs($user)->get('/oauth/authorize?'.http_build_query([
            'client_id' => $id, 'redirect_uri' => self::REDIRECT, 'response_type' => 'code', 'scope' => 'profile',
            'state' => 's', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256',
        ]))->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $query);

        $this->post('/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => $id, 'client_secret' => $secret,
            'redirect_uri' => self::REDIRECT, 'code' => $query['code'], 'code_verifier' => 'mauvais-verificateur-'.str_repeat('y', 50),
        ])->assertStatus(400);
    }

    public function test_wrong_redirect_uri_is_refused(): void
    {
        [$id] = $this->studioClient();
        $this->actingAs(User::factory()->create())->get('/oauth/authorize?'.http_build_query([
            'client_id' => $id, 'redirect_uri' => 'https://pirate.example/callback', 'response_type' => 'code', 'scope' => 'profile', 'state' => 's',
        ]))->assertStatus(401);
    }

    public function test_guest_is_sent_to_login_then_back_to_the_module(): void
    {
        [$id, $secret] = $this->studioClient();
        $user = User::factory()->create(['email' => 'formateur@example.test', 'password' => Hash::make('un-mot-de-passe-long')]);
        $url = '/oauth/authorize?'.http_build_query([
            'client_id' => $id, 'redirect_uri' => self::REDIRECT, 'response_type' => 'code', 'scope' => 'profile', 'state' => 's',
        ]);

        $this->get($url)->assertRedirect(route('login'));
        $this->post('/connexion', ['email' => 'formateur@example.test', 'password' => 'un-mot-de-passe-long'])
            ->assertRedirect(url($url));
    }

    public function test_external_client_must_ask_for_consent(): void
    {
        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Application externe', ['https://externe.example/cb']);
        $this->actingAs(User::factory()->create())->get('/oauth/authorize?'.http_build_query([
            'client_id' => $client->getKey(), 'redirect_uri' => 'https://externe.example/cb', 'response_type' => 'code', 'scope' => 'profile', 'state' => 's',
        ]))->assertOk()->assertSee('Autoriser Application externe');
    }

    public function test_me_requires_a_valid_token_with_profile_scope(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->withToken('nimporte-quoi')->getJson('/api/v1/me')->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        Passport::actingAs(User::factory()->create(), ['groups:read']);
        $this->getJson('/api/v1/me')->assertForbidden();
    }

    public function test_logout_from_module_revokes_every_token(): void
    {
        [$id, $secret] = $this->studioClient();
        $user = User::factory()->create();
        $tokens = $this->login($user, $id, $secret);
        $this->me($tokens['access_token'])->assertOk();

        $this->actingAs($user)->get('/deconnexion?retour='.urlencode('https://studio-indeform.mowd.fr'))
            ->assertRedirect('https://studio-indeform.mowd.fr');
        $this->assertGuest('web');

        $this->me($tokens['access_token'])->assertUnauthorized();
        $this->post('/oauth/token', [
            'grant_type' => 'refresh_token', 'client_id' => $id, 'client_secret' => $secret, 'refresh_token' => $tokens['refresh_token'],
        ])->assertStatus(400);
    }

    public function test_logout_on_the_compte_also_revokes_tokens(): void
    {
        [$id, $secret] = $this->studioClient();
        $user = User::factory()->create();
        $tokens = $this->login($user, $id, $secret);

        $this->actingAs($user)->post('/deconnexion')->assertRedirect(route('login'));
        $this->me($tokens['access_token'])->assertUnauthorized();
    }

    public function test_logout_return_url_must_be_a_known_module(): void
    {
        $this->get('/deconnexion?retour='.urlencode('https://pirate.example'))->assertRedirect(route('login'));
        $this->get('/deconnexion?retour='.urlencode('javascript:alert(1)'))->assertRedirect(route('login'));
        $this->get('/deconnexion?retour='.urlencode('https://pilot-indeform.mowd.fr/tableau'))->assertRedirect('https://pilot-indeform.mowd.fr/tableau');
    }

    public function test_logout_return_url_without_scheme_comes_back_in_https(): void
    {
        $this->get('/deconnexion?retour='.urlencode('pilot-indeform.mowd.fr'))->assertRedirect('https://pilot-indeform.mowd.fr');
        $this->get('/deconnexion?retour='.urlencode('pilot-indeform.mowd.fr/tableau'))->assertRedirect('https://pilot-indeform.mowd.fr/tableau');
        $this->get('/deconnexion?retour='.urlencode('pirate.example/pilot-indeform.mowd.fr'))->assertRedirect(route('login'));
        $this->get('/deconnexion?retour='.urlencode('//pilot-indeform.mowd.fr'))->assertRedirect(route('login'));
        $this->get('/deconnexion?retour='.urlencode('pilot-indeform.mowd.fr@pirate.example'))->assertRedirect(route('login'));
    }

    public function test_suspended_account_loses_api_access(): void
    {
        [$id, $secret] = $this->studioClient();
        $user = User::factory()->create();
        $tokens = $this->login($user, $id, $secret);

        $user->forceFill(['suspended_at' => now()])->save();
        $this->me($tokens['access_token'])->assertUnauthorized()->assertJsonPath('error', 'account_suspended');
        $this->me($tokens['access_token'])->assertUnauthorized(); // jetons révoqués
    }

    public function test_client_command_refuses_to_replace_silently(): void
    {
        $this->studioClient();
        $first = Module::find('studio')->oauth_client_id;

        $this->artisan('compte:client-oauth', ['module' => 'studio'])->assertFailed();
        $this->artisan('compte:client-oauth', ['module' => 'studio', '--remplacer' => true])->assertSuccessful();
        $this->assertNotSame($first, Module::find('studio')->oauth_client_id);
        $this->assertTrue(Passport::client()->find($first)->revoked);
        $this->artisan('compte:client-oauth', ['module' => 'inconnu'])->assertFailed();
    }

    public function test_studio_accounts_are_imported_with_same_uuid_and_password(): void
    {
        $existing = User::factory()->create(['email' => 'deja@example.test']);
        $file = tempnam(sys_get_temp_dir(), 'comptes');
        $map = tempnam(sys_get_temp_dir(), 'map');
        file_put_contents($file, json_encode(['format' => 'formstudio-accounts', 'version' => 1, 'accounts' => [
            [
                'uuid' => '0193aaaa-0000-7000-8000-000000000001', 'name' => 'Testeuse', 'email' => 'testeuse@example.test',
                'password_hash' => Hash::make('mot-de-passe-studio'), 'email_verified_at' => null, 'created_at' => '2026-11-27T10:00:00+00:00',
                'workspace' => ['uuid' => '0193bbbb-0000-7000-8000-000000000001', 'name' => 'Espace de Testeuse'],
            ],
            [
                'uuid' => '0193aaaa-0000-7000-8000-000000000002', 'name' => 'Déjà là', 'email' => 'deja@example.test',
                'password_hash' => Hash::make('autre'), 'email_verified_at' => null, 'created_at' => null,
                'workspace' => ['uuid' => '0193bbbb-0000-7000-8000-000000000002', 'name' => 'Espace'],
            ],
        ]]));

        $this->artisan('compte:import-studio', ['file' => $file, '--correspondances' => $map])->assertSuccessful();

        $imported = User::firstWhere('uuid', '0193aaaa-0000-7000-8000-000000000001');
        $this->assertTrue(Hash::check('mot-de-passe-studio', $imported->password));
        $this->assertSame('0193bbbb-0000-7000-8000-000000000001', $imported->currentWorkspace->uuid);
        $this->assertSame('active', $imported->currentWorkspace->entitlements()->firstWhere('module_code', 'studio')->status);
        $this->assertTrue($existing->currentWorkspace->entitlements()->where('module_code', 'studio')->exists());
        $this->assertSame(2, User::count());

        $correspondances = json_decode(file_get_contents($map), true);
        $this->assertSame($existing->uuid, $correspondances['users']['0193aaaa-0000-7000-8000-000000000002']);
        $this->assertSame($existing->currentWorkspace->uuid, $correspondances['workspaces']['0193bbbb-0000-7000-8000-000000000002']);
        $this->assertArrayNotHasKey('0193aaaa-0000-7000-8000-000000000001', $correspondances['users']);

        // Rejouer l'import ne crée rien de plus.
        $this->artisan('compte:import-studio', ['file' => $file, '--correspondances' => $map])->assertSuccessful();
        $this->assertSame(2, User::count());
        $this->assertSame(2, WorkspaceModule::where('module_code', 'studio')->count());
        $this->assertSame(2, Workspace::count());
    }
}

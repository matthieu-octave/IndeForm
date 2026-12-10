<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\AuditLog;
use App\Models\Feedback;
use App\Models\SyncEvent;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceModule;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** Suppression d'un compte depuis la console, et journal d'événements lu par les modules. */
class DeleteAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['account_type' => 'internal']);
        $this->admin->forceFill(['is_admin' => true])->save();
        if (! file_exists(storage_path('oauth-private.key'))) {
            Artisan::call('passport:keys', ['--force' => true]);
        }
    }

    public function test_admin_deletes_an_account_after_typing_its_address(): void
    {
        $this->actingAs($this->admin);
        $user = User::factory()->create(['email' => 'testeur@example.test', 'account_type' => 'beta']);
        $workspace = $user->currentWorkspace;
        WorkspaceModule::create(['workspace_id' => $workspace->id, 'module_code' => 'pilot', 'status' => 'trial', 'source' => 'trial']);
        DB::table('invitation_tokens')->insert(['email' => 'testeur@example.test', 'token' => 'x', 'created_at' => now()]);
        DB::table('sessions')->insert(['id' => 'sess-1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $feedback = Feedback::create(['user_id' => $user->id, 'kind' => 'bug', 'module' => 'pilot', 'severity' => 'minor',
            'subject' => '[TEST]', 'description' => 'Essai', 'last_activity_at' => now()]);

        // Mauvaise adresse : rien n'est supprimé.
        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('deleteAccount')->table($user), ['confirmation' => 'autre@example.test'])
            ->assertHasFormErrors(['confirmation']);
        $this->assertFalse($user->fresh()->trashed());

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('deleteAccount')->table($user), ['confirmation' => 'Testeur@example.test'])
            ->assertHasNoFormErrors();

        $trashed = User::withTrashed()->find($user->id);
        $this->assertTrue($trashed->trashed());
        $this->assertStringContainsString('testeur@example.test', $trashed->admin_note);
        $this->assertFalse(User::withTrashed()->where('email', 'testeur@example.test')->exists(), 'adresse libérée');
        $this->assertTrue(Workspace::withTrashed()->find($workspace->id)->trashed());
        $this->assertSame('cancelled', WorkspaceModule::firstWhere('workspace_id', $workspace->id)->status);
        $this->assertSame(0, DB::table('invitation_tokens')->count());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertTrue(AuditLog::where('action', 'account.deleted')->where('subject_uuid', $user->uuid)->exists());
        $this->assertNotNull(Feedback::find($feedback->id), 'les retours bêta restent dans la console');

        $event = SyncEvent::sole();
        $this->assertSame('workspace.deleted', $event->type);
        $this->assertSame(['workspace' => $workspace->uuid, 'user' => $user->uuid, 'modules' => ['pilot']], $event->payload);

        // L'adresse peut être réinvitée.
        $this->assertNotNull(User::factory()->create(['email' => 'testeur@example.test']));
    }

    public function test_guards_hide_the_action(): void
    {
        $this->actingAs($this->admin);
        $otherAdmin = User::factory()->create();
        $otherAdmin->forceFill(['is_admin' => true])->save();
        $member = User::factory()->create();
        $shared = User::factory()->create();
        $shared->currentWorkspace->users()->attach($member->id, ['role' => 'member']);

        Livewire::test(ListUsers::class)
            ->assertActionHidden(TestAction::make('deleteAccount')->table($this->admin))
            ->assertActionHidden(TestAction::make('deleteAccount')->table($otherAdmin))
            ->assertActionHidden(TestAction::make('deleteAccount')->table($shared))
            ->assertActionVisible(TestAction::make('deleteAccount')->table($member));
    }

    public function test_delete_from_the_edit_page_returns_to_the_list(): void
    {
        $this->actingAs($this->admin);
        $user = User::factory()->create();

        Livewire::test(EditUser::class, ['record' => $user->uuid])
            ->callAction('deleteAccount', ['confirmation' => $user->email])
            ->assertRedirect();
        $this->assertTrue(User::withTrashed()->find($user->id)->trashed());
    }

    public function test_deleted_account_tokens_no_longer_work(): void
    {
        $user = User::factory()->create();
        $token = $this->userToken($user);
        $this->withToken($token)->getJson('/api/v1/me')->assertOk();

        $this->actingAs($this->admin);
        Livewire::test(ListUsers::class)->callAction(TestAction::make('deleteAccount')->table($user), ['confirmation' => $user->email]);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    /** Connexion unique complète d'un utilisateur sur le module Pilot : renvoie son jeton d'accès. */
    private function userToken(User $user): string
    {
        [$id, $secret] = $this->client('pilot');
        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $location = $this->actingAs($user)->get('/oauth/authorize?'.http_build_query([
            'client_id' => $id, 'redirect_uri' => 'https://pilot.example/cb', 'response_type' => 'code',
            'scope' => 'profile', 'state' => 'etat', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256',
        ]))->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $token = $this->post('/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => $id, 'client_secret' => $secret,
            'redirect_uri' => 'https://pilot.example/cb', 'code' => $query['code'], 'code_verifier' => $verifier,
        ])->assertOk()->json('access_token');
        auth()->logout();
        $this->app['auth']->forgetGuards();

        return $token;
    }

    /** @return array{0: string, 1: string} identifiant et secret du client du module, comme « compte:client-oauth » */
    private function client(string $module): array
    {
        Artisan::call('compte:client-oauth', ['module' => $module, '--redirect' => 'https://'.$module.'.example/cb']);
        $output = Artisan::output();
        preg_match('/INDEFORM_CLIENT_ID=(\S+)/', $output, $id);
        preg_match('/INDEFORM_CLIENT_SECRET=(\S+)/', $output, $secret);

        return [$id[1], $secret[1]];
    }

    /** Client du module, comme le crée « compte:client-oauth ». */
    private function moduleToken(string $module): string
    {
        [$id, $secret] = $this->client($module);

        return $this->post('/oauth/token', ['grant_type' => 'client_credentials', 'client_id' => $id, 'client_secret' => $secret, 'scope' => 'events:read'])
            ->assertOk()->json('access_token');
    }

    public function test_module_reads_only_its_events_with_a_machine_token(): void
    {
        $pilot = SyncEvent::emit('workspace.deleted', null, null, ['user' => 'u-1', 'modules' => ['pilot']]);
        SyncEvent::emit('workspace.deleted', null, null, ['user' => 'u-2', 'modules' => ['studio']]);
        $token = $this->moduleToken('pilot');

        $page = $this->withToken($token)->getJson('/api/v1/events?after=0')->assertOk()->json();
        $this->assertCount(1, $page['events']);
        $this->assertSame($pilot->id, $page['events'][0]['id']);
        $this->assertSame(['user' => 'u-1'], $page['events'][0]['payload']);
        $this->assertSame(SyncEvent::max('id'), $page['next_cursor']);
        $this->assertFalse($page['has_more']);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/events?after='.$page['next_cursor'])->assertOk()->assertJsonCount(0, 'events');
    }

    public function test_events_refuse_a_user_token(): void
    {
        $token = $this->userToken(User::factory()->create());

        $this->withToken($token)->getJson('/api/v1/events')->assertUnauthorized();
    }
}

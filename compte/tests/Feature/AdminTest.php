<?php

namespace Tests\Feature;

use App\Actions\CreateAccount;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Workspaces\Pages\EditWorkspace;
use App\Filament\Resources\Workspaces\RelationManagers\EntitlementsRelationManager;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\InviteUser;
use App\Support\Entitlements;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** Console d'administration Filament. */
class AdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['account_type' => 'internal']);
        $this->admin->forceFill(['is_admin' => true])->save();
    }

    public function test_console_is_reserved_to_admins(): void
    {
        $this->get('/admin')->assertRedirect('/connexion');
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();

        $this->actingAs($this->admin);
        foreach (['/admin', '/admin/users', '/admin/users/create', '/admin/workspaces', '/admin/audit-logs'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/admin/workspaces/'.$this->admin->currentWorkspace->uuid.'/edit')->assertOk();
    }

    public function test_admin_creates_a_beta_account_with_modules_and_invitation(): void
    {
        Notification::fake();
        $this->actingAs($this->admin);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Collègue Formatrice', 'email' => 'collegue@example.test', 'account_type' => 'beta',
                'modules' => ['pilot', 'studio'], 'ends_at' => now()->addMonths(3)->toDateString(),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::firstWhere('email', 'collegue@example.test');
        $this->assertSame('beta', $user->account_type);
        $this->assertTrue($user->isPendingInvitation());
        $this->assertSame($this->admin->id, $user->invited_by);
        $rows = $user->currentWorkspace->entitlements()->orderBy('module_code')->get();
        $this->assertSame(['pilot', 'studio'], $rows->pluck('module_code')->all());
        $this->assertSame(['active', 'active'], $rows->pluck('status')->all());
        $this->assertSame('beta', $rows->first()->source);
        $this->assertNotNull($rows->first()->ends_at);
        Notification::assertSentTo($user, InviteUser::class);
    }

    public function test_studio_alone_is_refused_for_a_beta_account(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'X', 'email' => 'x@example.test', 'account_type' => 'beta', 'modules' => ['studio']])
            ->call('create')
            ->assertHasFormErrors(['modules']);
        $this->assertNull(User::firstWhere('email', 'x@example.test'));
    }

    public function test_admin_can_suspend_and_reactivate_but_not_himself(): void
    {
        $this->actingAs($this->admin);
        $user = User::factory()->create();

        Livewire::test(ListUsers::class)
            ->assertActionHidden(TestAction::make('suspend')->table($this->admin))
            ->callAction(TestAction::make('suspend')->table($user));
        $this->assertTrue($user->fresh()->isSuspended());

        Livewire::test(ListUsers::class)->callAction(TestAction::make('reactivate')->table($user));
        $this->assertFalse($user->fresh()->isSuspended());
    }

    public function test_admin_activates_a_module_on_a_workspace(): void
    {
        $this->actingAs($this->admin);
        $user = User::factory()->create();
        $workspace = $user->currentWorkspace;

        Livewire::test(EntitlementsRelationManager::class, ['ownerRecord' => $workspace, 'pageClass' => EditWorkspace::class])
            ->callAction(TestAction::make('create')->table(), [
                'module_code' => 'pilot', 'status' => 'trial', 'source' => 'trial',
            ]);

        $this->assertSame('trial', $workspace->entitlements()->firstWhere('module_code', 'pilot')->status);
    }

    public function test_extend_adds_thirty_days(): void
    {
        $this->actingAs($this->admin);
        $user = User::factory()->create();
        $row = Entitlements::grant($user->currentWorkspace, 'pilot', 'trial', 'trial', now()->addDays(5));

        Livewire::test(EntitlementsRelationManager::class, ['ownerRecord' => $user->currentWorkspace, 'pageClass' => EditWorkspace::class])
            ->callAction(TestAction::make('extend')->table($row));

        $this->assertEqualsWithDelta(now()->addDays(35)->timestamp, $row->fresh()->ends_at->timestamp, 5);
    }

    public function test_extend_cannot_reactivate_studio_without_pilot(): void
    {
        $this->actingAs($this->admin);
        $user = User::factory()->create();
        Entitlements::grant($user->currentWorkspace, 'pilot');
        $studio = Entitlements::grant($user->currentWorkspace, 'studio', 'active', 'manual', now()->subDay());
        $user->currentWorkspace->entitlements()->where('module_code', 'pilot')->update(['status' => 'suspended']);
        $studio->update(['status' => 'suspended']);

        Livewire::test(EntitlementsRelationManager::class, ['ownerRecord' => $user->currentWorkspace, 'pageClass' => EditWorkspace::class])
            ->callAction(TestAction::make('extend')->table($studio));

        $this->assertSame('suspended', $studio->fresh()->status);
    }

    public function test_audit_log_names_the_admin_as_author(): void
    {
        Notification::fake();
        $this->actingAs($this->admin);
        $user = User::factory()->create();

        Livewire::test(EntitlementsRelationManager::class, ['ownerRecord' => $user->currentWorkspace, 'pageClass' => EditWorkspace::class])
            ->callAction(TestAction::make('create')->table(), ['module_code' => 'pilot', 'status' => 'active', 'source' => 'manual']);

        $this->assertSame($this->admin->id, AuditLog::where('action', 'modules.changed')->latest('id')->first()->user_id);
    }

    public function test_changing_the_email_of_a_pending_invitation_sends_a_new_invitation(): void
    {
        Notification::fake();
        $this->actingAs($this->admin);
        $pending = app(CreateAccount::class)('Invitée', 'faute@example.test', null, 'beta');

        Livewire::test(EditUser::class, ['record' => $pending->uuid])
            ->fillForm(['email' => 'bonne@example.test'])
            ->call('save')
            ->assertHasNoFormErrors();

        Notification::assertSentTo($pending->fresh(), InviteUser::class);
        $this->assertSame($this->admin->id, AuditLog::where('action', 'invitation.sent')->latest('id')->first()->user_id);
    }
}

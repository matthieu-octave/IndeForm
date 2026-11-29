<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Fusion de deux comptes : compte:merge-accounts. */
class MergeAccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicate_is_merged_into_kept_account(): void
    {
        $keeper = User::factory()->create(['email' => 'admin@example.test', 'account_type' => 'internal', 'is_admin' => true]);
        $duplicate = User::factory()->create(['email' => 'studio@example.test', 'account_type' => 'beta']);
        WorkspaceModule::create(['workspace_id' => $duplicate->current_workspace_id, 'module_code' => 'studio', 'status' => 'active', 'source' => 'manual']);
        WorkspaceModule::create(['workspace_id' => $duplicate->current_workspace_id, 'module_code' => 'pilot', 'status' => 'trial', 'source' => 'trial']);
        WorkspaceModule::create(['workspace_id' => $keeper->current_workspace_id, 'module_code' => 'pilot', 'status' => 'active', 'source' => 'manual']);
        $oldUuid = $duplicate->uuid;
        $oldWorkspaceUuid = $duplicate->currentWorkspace->uuid;
        $map = tempnam(sys_get_temp_dir(), 'map');

        $this->artisan('compte:merge-accounts', ['doublon' => 'studio@example.test', 'garde' => 'admin@example.test', '--correspondances' => $map, '--force' => true])
            ->assertSuccessful();

        $keeper->refresh();
        $this->assertTrue($keeper->is_admin);
        $this->assertSame('internal', $keeper->account_type);
        $this->assertSame('active', $keeper->currentWorkspace->entitlements()->firstWhere('module_code', 'studio')->status);
        $this->assertSame('active', $keeper->currentWorkspace->entitlements()->firstWhere('module_code', 'pilot')->status, 'le meilleur statut est gardé');
        $this->assertSame(2, WorkspaceModule::count());

        $this->assertNull(User::firstWhere('uuid', $oldUuid));
        $trashed = User::withTrashed()->firstWhere('uuid', $oldUuid);
        $this->assertNotNull($trashed->deleted_at);
        $this->assertStringContainsString('studio@example.test', $trashed->admin_note);
        $this->assertFalse(User::withTrashed()->where('email', 'studio@example.test')->exists(), 'adresse libérée');
        $this->assertNotNull(Workspace::withTrashed()->firstWhere('uuid', $oldWorkspaceUuid)->deleted_at);
        $this->assertTrue(AuditLog::where('action', 'account.merged')->exists());

        $correspondances = json_decode(file_get_contents($map), true);
        $this->assertSame($keeper->uuid, $correspondances['users'][$oldUuid]);
        $this->assertSame($keeper->currentWorkspace->uuid, $correspondances['workspaces'][$oldWorkspaceUuid]);

        // L'adresse libérée peut devenir celle du compte gardé.
        $keeper->forceFill(['email' => 'studio@example.test'])->save();
        $this->assertSame('studio@example.test', $keeper->fresh()->email);
    }

    public function test_merge_refuses_unknown_or_identical_accounts(): void
    {
        User::factory()->create(['email' => 'admin@example.test']);

        $this->artisan('compte:merge-accounts', ['doublon' => 'inconnu@example.test', 'garde' => 'admin@example.test', '--force' => true])->assertFailed();
        $this->artisan('compte:merge-accounts', ['doublon' => 'admin@example.test', 'garde' => 'admin@example.test', '--force' => true])->assertFailed();
        $this->assertSame(1, User::count());
    }
}

<?php

namespace Tests\Feature;

use App\Actions\CreateAccount;
use App\Models\CourseModule;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Fusion de comptes : studio:link-accounts --fusionner verse les données dans le compte gardé. */
class MergeAccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_data_moves_to_existing_account_with_merge_option(): void
    {
        $old = app(CreateAccount::class)('Ancien', 'studio@example.test', 'un-mot-de-passe-long');
        $kept = app(CreateAccount::class)('Admin', 'admin@example.test', 'un-mot-de-passe-long');
        $this->actingAs($old);
        $module = CourseModule::create(['title' => 'Module à garder']);
        $oldUuid = $old->uuid;
        $oldWorkspaceUuid = $old->workspace->uuid;
        $file = tempnam(sys_get_temp_dir(), 'map');
        file_put_contents($file, json_encode([
            'users' => [$oldUuid => $kept->uuid],
            'workspaces' => [$oldWorkspaceUuid => $kept->workspace->uuid],
        ]));

        // Sans l'option, rien ne bouge.
        $this->artisan('studio:link-accounts', ['file' => $file])->assertSuccessful();
        $this->assertSame(2, User::count());
        $this->assertSame($old->workspace_id, CourseModule::withoutGlobalScopes()->find($module->id)->workspace_id);

        $this->artisan('studio:link-accounts', ['file' => $file, '--fusionner' => true])->assertSuccessful();
        $this->assertSame(1, User::count());
        $this->assertNull(User::firstWhere('uuid', $oldUuid));
        $this->assertNull(Workspace::firstWhere('uuid', $oldWorkspaceUuid));
        $this->assertSame($kept->workspace_id, CourseModule::withoutGlobalScopes()->find($module->id)->workspace_id);

        // Rejouer ne casse rien.
        $this->artisan('studio:link-accounts', ['file' => $file, '--fusionner' => true])->assertSuccessful();
        $this->assertSame(1, CourseModule::withoutGlobalScopes()->count());
    }

    public function test_uuids_are_simply_adopted_when_kept_account_is_not_yet_in_studio(): void
    {
        $old = app(CreateAccount::class)('Ancien', 'studio@example.test', 'un-mot-de-passe-long');
        $file = tempnam(sys_get_temp_dir(), 'map');
        file_put_contents($file, json_encode([
            'users' => [$old->uuid => '0193aaaa-0000-7000-8000-00000000000a'],
            'workspaces' => [$old->workspace->uuid => '0193bbbb-0000-7000-8000-00000000000b'],
        ]));

        $this->artisan('studio:link-accounts', ['file' => $file, '--fusionner' => true])->assertSuccessful();
        $this->assertSame('0193aaaa-0000-7000-8000-00000000000a', $old->fresh()->uuid);
        $this->assertSame('0193bbbb-0000-7000-8000-00000000000b', $old->fresh()->workspace->uuid);
    }
}

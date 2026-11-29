<?php

namespace Tests\Feature;

use App\Actions\CreateAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Reprise des comptes Studio par le Compte Indé'Form (spec § 7). */
class AccountTransferTest extends TestCase
{
    use RefreshDatabase;

    public function test_accounts_get_uuids_and_are_exported_with_password_hash(): void
    {
        $user = app(CreateAccount::class)('Testeuse', 'testeuse@example.test', 'un-mot-de-passe-long');
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $user->uuid);
        $this->assertNotNull($user->workspace->uuid);

        Artisan::call('studio:export-accounts');
        $data = json_decode(Artisan::output(), true);

        $this->assertSame('formstudio-accounts', $data['format']);
        $this->assertSame($user->uuid, $data['accounts'][0]['uuid']);
        $this->assertSame($user->workspace->uuid, $data['accounts'][0]['workspace']['uuid']);
        $this->assertTrue(Hash::check('un-mot-de-passe-long', $data['accounts'][0]['password_hash']));
    }

    public function test_link_accounts_adopts_compte_uuids(): void
    {
        $user = app(CreateAccount::class)('Matthieu', 'matthieu@example.test', 'un-mot-de-passe-long');
        $file = tempnam(sys_get_temp_dir(), 'map');
        file_put_contents($file, json_encode([
            'users' => [$user->uuid => '0193aaaa-0000-7000-8000-00000000000a'],
            'workspaces' => [$user->workspace->uuid => '0193bbbb-0000-7000-8000-00000000000b'],
        ]));

        $this->artisan('studio:link-accounts', ['file' => $file])->assertSuccessful();

        $user->refresh();
        $this->assertSame('0193aaaa-0000-7000-8000-00000000000a', $user->uuid);
        $this->assertSame('0193bbbb-0000-7000-8000-00000000000b', $user->workspace->uuid);
        $this->assertSame(1, User::count());
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Entitlements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tableau de bord : une tuile par module, selon les droits de l'espace. */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_lists_every_module_with_its_state(): void
    {
        $user = User::factory()->create();
        Entitlements::grant($user->currentWorkspace, 'pilot', 'trial', 'trial', now()->addDays(20));

        $this->actingAs($user)->get('/')->assertOk()
            ->assertSee('Form’Pilot')->assertSee('Ouvrir Form’Pilot')->assertSee('https://pilot-indeform.mowd.fr')->assertSee('Essai')
            ->assertSee('Form’Studio')->assertSee('Demander l’accès')->assertDontSee('Ouvrir Form’Studio')
            ->assertSee('Form’Stats')->assertSee('Bientôt')
            ->assertSee('Compléter votre compte');
    }

    public function test_studio_shows_preview_instead_of_active(): void
    {
        $user = User::factory()->create();
        Entitlements::grant($user->currentWorkspace, 'pilot', 'active');
        Entitlements::grant($user->currentWorkspace, 'studio', 'active');

        $this->actingAs($user)->get('/')->assertOk()
            ->assertSee('Ouvrir Form’Studio')
            ->assertSeeInOrder(['Form’Pilot', 'Actif', 'Form’Studio', 'Preview']);
    }

    public function test_suspended_module_is_not_opened_and_admin_link_is_for_admins_only(): void
    {
        $user = User::factory()->create();
        Entitlements::grant($user->currentWorkspace, 'pilot', 'suspended');

        $this->actingAs($user)->get('/')->assertOk()->assertDontSee('Ouvrir Form’Pilot')->assertSee('Suspendu')->assertDontSee('Administration');

        $user->forceFill(['is_admin' => true])->save();
        $this->get('/')->assertSee('Administration');
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Charte commune Indé’Form (shared/indeform-ui) : en-tête, sélecteur de modules, console. */
class CharteTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_use_the_shared_stylesheet_without_menus(): void
    {
        $this->get('/connexion')->assertOk()
            ->assertSee('vendor/indeform/indeform.css', false)
            ->assertSee('class="site-header"', false)
            ->assertSee('le portail des formateurs indépendants')
            ->assertDontSee('Changer de module');
    }

    public function test_dashboard_has_module_switcher_and_user_menu(): void
    {
        $user = User::factory()->create(['name' => 'Camille Martin']);

        $this->actingAs($user)->get('/')->assertOk()
            ->assertSee('Changer de module')
            ->assertSee('https://studio-indeform.mowd.fr/', false)
            ->assertSee('https://pilot-indeform.mowd.fr/', false)
            ->assertSee('Form’Quali')
            ->assertSee('>CM<', false)
            ->assertSee('Se déconnecter')
            ->assertDontSee('Retour au portail Indé’Form');
    }

    public function test_admin_console_wears_the_suite_branding(): void
    {
        $admin = User::factory()->create(['account_type' => 'internal']);
        $admin->forceFill(['is_admin' => true])->save();

        $this->actingAs($admin)->get('/admin')->assertOk()
            ->assertSee('vendor/indeform/indeform-filament.css', false)
            ->assertSee('Changer de module')
            ->assertSee('Retour au portail');
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Charte commune Indé’Form (shared/indeform-ui) : en-tête, sélecteur de modules, retour au portail. */
class CharteTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_uses_the_shared_header(): void
    {
        $this->get('/connexion')->assertOk()
            ->assertSee('vendor/indeform/indeform.css', false)
            ->assertSee('une solution Indé’Form')
            ->assertDontSee('Changer de module');
    }

    public function test_connected_pages_link_back_to_the_portal_and_other_modules(): void
    {
        $this->actingAs(User::factory()->create())->get('/modules')->assertOk()
            ->assertSee('Changer de module')
            ->assertSee('Retour au portail Indé’Form')
            ->assertSee('https://compte-indeform.mowd.fr/', false)
            ->assertSee('https://pilot-indeform.mowd.fr/', false)
            ->assertSee('aria-current="page"', false);
    }
}

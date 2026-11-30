<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Lien « Signaler un problème » vers la messagerie de la bêta (Compte Indé'Form). */
class FeedbackLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_link_points_to_the_compte_with_the_current_page(): void
    {
        config(['indeform.auth_mode' => 'indeform', 'indeform.url' => 'https://compte.test']);

        $this->actingAs(User::factory()->create())
            ->withSession(['indeform.checked_at' => now()->getTimestamp(), 'indeform.module_status' => 'active'])
            ->get('/clients?tri=nom')
            ->assertOk()
            ->assertSee('Signaler un problème')
            ->assertSee('https://compte.test/retours/nouveau?module=pilot&amp;page='.urlencode('http://localhost/clients?tri=nom'), false);
    }

    public function test_link_is_hidden_without_single_sign_on(): void
    {
        config(['indeform.auth_mode' => 'local']);

        $this->actingAs(User::factory()->create())->get('/clients')->assertOk()->assertDontSee('Signaler un problème');
    }
}

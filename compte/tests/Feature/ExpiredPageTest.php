<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Jeton CSRF expiré (419) : jamais de page « Page Expired ». */
class ExpiredPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_expired_form_returns_to_the_form_with_a_message_and_without_the_password(): void
    {
        Route::post('/_test-formulaire-expire', fn () => throw new TokenMismatchException)->middleware('web');

        $this->from('/connexion')
            ->post('/_test-formulaire-expire', ['email' => 'camille@example.test', 'password' => 'secret-saisi'])
            ->assertRedirect('/connexion')
            ->assertSessionHas('status')
            ->assertSessionHasInput('email', 'camille@example.test')
            ->assertSessionMissing('_old_input.password');
    }

    public function test_expired_logout_still_logs_out(): void
    {
        Route::post('/_test-deconnexion-expiree', fn () => throw new TokenMismatchException)->middleware('web')->name('logout');

        $this->actingAs(User::factory()->create())
            ->post('/_test-deconnexion-expiree')
            ->assertRedirect();
        $this->assertGuest();
    }

    public function test_expired_session_on_a_protected_page_goes_straight_to_login_with_the_message(): void
    {
        Route::get('/_test-page-protegee', fn () => 'ok')->middleware(['web', 'auth']);
        Route::post('/_test-page-protegee', fn () => throw new TokenMismatchException)->middleware('web');

        $this->from('/_test-page-protegee')
            ->followingRedirects()
            ->post('/_test-page-protegee', ['email' => 'camille@example.test'])
            ->assertOk()
            ->assertSee('La page était ouverte depuis trop longtemps', false);
    }

    public function test_livewire_requests_keep_the_419(): void
    {
        Route::post('/_test-livewire-expire', fn () => throw new TokenMismatchException)->middleware('web');

        $this->post('/_test-livewire-expire', [], ['X-Livewire' => 'true'])->assertStatus(419);
    }

    public function test_json_requests_keep_the_419(): void
    {
        Route::post('/_test-api-expiree', fn () => throw new TokenMismatchException)->middleware('web');

        $this->postJson('/_test-api-expiree')->assertStatus(419);
    }
}

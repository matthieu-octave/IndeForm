<?php

namespace Tests\Feature;

use App\Actions\CreateAccount;
use App\Http\Controllers\InvitationController;
use App\Notifications\InviteUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class InvitationTest extends TestCase
{
    use RefreshDatabase;

    public function test_invited_person_chooses_a_password_and_is_logged_in(): void
    {
        Notification::fake();
        $user = app(CreateAccount::class)('Invitée', 'invitee@example.test', null, 'beta');
        InvitationController::send($user);

        $token = null;
        Notification::assertSentTo($user, InviteUser::class, function (InviteUser $n) use ($user, &$token) {
            preg_match('#/invitation/([^?]+)#', $n->toMail($user)->actionUrl, $m);
            $token = $m[1] ?? null;

            return $token !== null;
        });

        $this->get('/invitation/'.$token.'?email=invitee@example.test')->assertOk()->assertSee('Choisissez le mot de passe');
        $this->post('/invitation', ['token' => 'faux', 'email' => 'invitee@example.test', 'password' => 'mon-mot-de-passe', 'password_confirmation' => 'mon-mot-de-passe'])
            ->assertSessionHasErrors('email');

        $this->post('/invitation', ['token' => $token, 'email' => 'invitee@example.test', 'password' => 'mon-mot-de-passe', 'password_confirmation' => 'mon-mot-de-passe'])
            ->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertFalse($user->fresh()->isPendingInvitation());
    }

    public function test_invitation_expires_after_seven_days(): void
    {
        Notification::fake();
        $user = app(CreateAccount::class)('Invitée', 'late@example.test', null, 'beta');
        $token = Password::broker('invitations')->createToken($user);

        $this->travel(8)->days();
        $this->post('/invitation', ['token' => $token, 'email' => 'late@example.test', 'password' => 'mon-mot-de-passe', 'password_confirmation' => 'mon-mot-de-passe'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}

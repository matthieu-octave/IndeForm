<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\AuditLog;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

/** Un refus du serveur d'e-mail (ex. 550 destinataire inconnu) ne doit jamais produire une page 500. */
class MailFailureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::extend('refus', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new TransportException('550 5.1.1 Recipient address rejected: User unknown in virtual mailbox table');
            }

            public function __toString(): string
            {
                return 'refus://';
            }
        });
        config(['mail.mailers.refus' => ['transport' => 'refus'], 'mail.default' => 'refus']);
    }

    public function test_forgotten_password_answers_normally_when_the_mail_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->post('/mot-de-passe-oublie', ['email' => $user->email])
            ->assertRedirect()
            ->assertSessionHas('status');
    }

    public function test_resending_an_invitation_warns_the_admin_when_the_mail_is_rejected(): void
    {
        $admin = User::factory()->create(['account_type' => 'internal']);
        $admin->forceFill(['is_admin' => true])->save();
        $invited = User::factory()->create(['account_type' => 'beta']);
        $invited->forceFill(['password' => null])->save();

        $this->actingAs($admin);
        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('resendInvitation')->table($invited))
            ->assertNotified('L’invitation n’a pas pu être envoyée à '.$invited->email);

        $this->assertFalse(AuditLog::where('action', 'invitation.sent')->exists());
    }

    public function test_resending_email_confirmation_shows_an_error_instead_of_a_500(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->from('/verifier-email')
            ->post(route('verification.send'))
            ->assertRedirect()
            ->assertSessionHasErrors('email');
    }
}

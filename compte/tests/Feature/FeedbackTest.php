<?php

namespace Tests\Feature;

use App\Filament\Resources\Feedback\Pages\ListFeedback;
use App\Filament\Resources\Feedback\Pages\ViewFeedback;
use App\Models\Feedback;
use App\Models\User;
use App\Notifications\FeedbackAnswered;
use App\Notifications\FeedbackReceived;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

/** Messagerie de la bêta : formulaire de retour, fil d'échanges, boîte de réception de la console. */
class FeedbackTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['account_type' => 'internal']);
        $this->admin->forceFill(['is_admin' => true])->save();
        $this->user = User::factory()->create(['account_type' => 'beta']);
    }

    private function bug(array $overrides = []): array
    {
        return array_merge([
            'kind' => 'bug', 'module' => 'pilot', 'severity' => 'blocking', 'frequency' => 'always',
            'subject' => 'Enregistrer ne répond pas',
            'context' => 'Je modifiais la date d’une intervention.',
            'description' => 'Rien ne se passe au clic.',
            'expected' => 'Que la date soit enregistrée.',
            'page_url' => 'https://pilot-indeform.mowd.fr/interventions?mois=2026-11',
        ], $overrides);
    }

    private function feedbackFor(User $user, array $attributes = []): Feedback
    {
        return Feedback::create(array_merge([
            'user_id' => $user->id, 'kind' => 'bug', 'module' => 'pilot', 'severity' => 'major',
            'subject' => 'Un bug', 'context' => 'Je travaillais', 'description' => 'Ça plante', 'last_activity_at' => now(),
        ], $attributes));
    }

    public function test_form_is_prefilled_from_the_module(): void
    {
        $this->get('/retours/nouveau')->assertRedirect('/connexion');

        $this->actingAs($this->user)
            ->get('/retours/nouveau?module=studio&page='.urlencode('https://studio-indeform.mowd.fr/modules/3'))
            ->assertOk()
            ->assertSee('<option value="studio" selected>', false)
            ->assertSee('value="https://studio-indeform.mowd.fr/modules/3"', false);

        // Une adresse qui n'est pas http(s) n'est jamais reprise.
        $this->get('/retours/nouveau?page='.urlencode('javascript:alert(1)'))->assertOk()->assertDontSee('javascript:alert');
    }

    public function test_user_sends_a_bug_with_screenshot_and_admin_is_notified(): void
    {
        Storage::fake('local');
        Notification::fake();

        $response = $this->actingAs($this->user)
            ->withHeader('User-Agent', 'Mozilla/5.0 (iPhone) Safari/604.1')
            ->post('/retours', $this->bug(['screenshot' => UploadedFile::fake()->image('capture.png', 400, 300)]));

        $feedback = Feedback::sole();
        $response->assertRedirect(route('feedback.show', $feedback))->assertSessionHas('status');
        $this->assertSame('new', $feedback->status);
        $this->assertTrue($feedback->unread_by_admin);
        $this->assertSame($this->user->id, $feedback->user_id);
        $this->assertSame('Mozilla/5.0 (iPhone) Safari/604.1', $feedback->user_agent);
        Storage::disk('local')->assertExists($feedback->screenshot_path);

        Notification::assertSentTo(new AnonymousNotifiable, FeedbackReceived::class,
            fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'contact@mowd.fr');

        $this->get(route('feedback.screenshot', $feedback))->assertOk();
    }

    public function test_screenshot_goes_to_the_configured_disk(): void
    {
        // Copie Vercel : FEEDBACK_DISK=s3 (Supabase Storage), le disque du conteneur n'étant pas conservé.
        config(['compte.feedback_disk' => 's3']);
        Storage::fake('s3');
        Storage::fake('local');
        Notification::fake();

        $this->actingAs($this->user)
            ->post('/retours', $this->bug(['screenshot' => UploadedFile::fake()->image('capture.png', 400, 300)]));

        $feedback = Feedback::sole();
        Storage::disk('s3')->assertExists($feedback->screenshot_path);
        Storage::disk('local')->assertMissing($feedback->screenshot_path);
        $this->get(route('feedback.screenshot', $feedback))->assertOk();
    }

    public function test_a_bug_needs_its_context_but_a_suggestion_does_not(): void
    {
        $this->actingAs($this->user)->post('/retours', $this->bug(['context' => '']))->assertSessionHasErrors('context');
        $this->post('/retours', $this->bug(['severity' => 'urgent']))->assertSessionHasErrors('severity');
        $this->post('/retours', $this->bug(['page_url' => 'javascript:alert(1)']))->assertSessionHasErrors('page_url');

        $this->post('/retours', $this->bug(['kind' => 'idea', 'context' => '', 'severity' => 'minor']))->assertSessionHasNoErrors();
        $this->assertNull(Feedback::sole()->frequency);
    }

    public function test_feedback_is_sent_even_when_the_mail_server_refuses(): void
    {
        $this->rejectMails();

        $this->actingAs($this->user)->post('/retours', $this->bug())->assertRedirect()->assertSessionHas('status');
        $this->assertSame(1, Feedback::count());
    }

    public function test_users_only_see_their_own_feedback(): void
    {
        $mine = $this->feedbackFor($this->user, ['subject' => 'Le mien']);
        $other = $this->feedbackFor(User::factory()->create(), ['subject' => 'Celui d’un autre', 'screenshot_path' => 'feedback/x.png']);

        $this->actingAs($this->user)->get('/retours')->assertOk()->assertSee('Le mien')->assertDontSee('Celui d’un autre');
        $this->get(route('feedback.show', $mine))->assertOk();
        $this->get(route('feedback.show', $other))->assertNotFound();
        $this->post(route('feedback.reply', $other), ['body' => 'Coucou'])->assertNotFound();
        $this->get(route('feedback.screenshot', $other))->assertNotFound();
    }

    public function test_admin_answers_and_the_user_sees_reply_status_and_gets_an_email(): void
    {
        Notification::fake();
        $feedback = $this->feedbackFor($this->user);

        $this->actingAs($this->admin);
        Livewire::test(ViewFeedback::class, ['record' => $feedback->uuid])
            ->callAction(TestAction::make('answer'), ['body' => 'Merci, c’est corrigé dans la prochaine version.', 'status' => 'handled'])
            ->assertHasNoFormErrors()
            ->assertNotified('Réponse envoyée à '.$this->user->email);

        $feedback->refresh();
        $this->assertSame('handled', $feedback->status);
        $this->assertTrue($feedback->unread_by_user);
        $this->assertFalse($feedback->unread_by_admin);
        Notification::assertSentTo($this->user, FeedbackAnswered::class);

        // Côté utilisateur : badge de nouvelle réponse, puis réponse et statut visibles dans le fil.
        $this->actingAs($this->user)->get('/retours')->assertSee('nouvelle réponse')->assertSee('Traité');
        $this->get(route('feedback.show', $feedback))
            ->assertSee('Merci, c’est corrigé dans la prochaine version.')
            ->assertSee('Statut passé à <strong>Traité</strong>', false);
        $this->assertFalse($feedback->fresh()->unread_by_user);
    }

    public function test_status_change_alone_is_visible_but_not_emailed(): void
    {
        Notification::fake();
        $feedback = $this->feedbackFor($this->user);

        $this->actingAs($this->admin);
        Livewire::test(ViewFeedback::class, ['record' => $feedback->uuid])
            ->callAction(TestAction::make('answer'), ['body' => '', 'status' => 'resolved'])
            ->assertNotified('Statut mis à jour : Résolu');

        $this->assertSame('resolved', $feedback->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_reply_is_kept_when_the_email_is_refused(): void
    {
        $this->rejectMails();
        $feedback = $this->feedbackFor($this->user);

        $this->actingAs($this->admin);
        Livewire::test(ViewFeedback::class, ['record' => $feedback->uuid])
            ->callAction(TestAction::make('answer'), ['body' => 'Pouvez-vous m’envoyer une capture ?', 'status' => 'acknowledged'])
            ->assertNotified('Réponse enregistrée, mais l’e-mail n’a pas pu partir');

        $this->assertSame(2, $feedback->messages()->count());
        $this->assertSame('acknowledged', $feedback->fresh()->status);
    }

    public function test_user_follow_up_comes_back_unread_in_the_inbox(): void
    {
        $feedback = $this->feedbackFor($this->user, ['unread_by_admin' => false, 'status' => 'acknowledged']);

        $this->actingAs($this->user)->post(route('feedback.reply', $feedback), ['body' => 'Voici une précision.'])
            ->assertRedirect(route('feedback.show', $feedback));
        $this->assertTrue($feedback->fresh()->unread_by_admin);

        $this->actingAs($this->admin);
        $this->get('/admin/retours')->assertOk()->assertSee('Un bug');
        $this->get('/admin/retours/'.$feedback->uuid)->assertOk()->assertSee('Voici une précision.');
        $this->assertFalse($feedback->fresh()->unread_by_admin);
    }

    public function test_inbox_is_reserved_to_admins_and_hides_resolved_by_default(): void
    {
        $open = $this->feedbackFor($this->user, ['subject' => 'Ouvert']);
        $closed = $this->feedbackFor($this->user, ['subject' => 'Clos', 'status' => 'resolved']);

        $this->actingAs($this->user)->get('/admin/retours')->assertForbidden();

        $this->actingAs($this->admin);
        Livewire::test(ListFeedback::class)->assertCanSeeTableRecords([$open])->assertCanNotSeeTableRecords([$closed]);
    }

    private function rejectMails(): void
    {
        Mail::extend('refus', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new TransportException('550 5.1.1 User unknown');
            }

            public function __toString(): string
            {
                return 'refus://';
            }
        });
        config(['mail.mailers.refus' => ['transport' => 'refus'], 'mail.default' => 'refus']);
    }
}

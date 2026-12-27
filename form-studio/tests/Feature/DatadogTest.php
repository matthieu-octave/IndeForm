<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Mowd\IndeformDatadog\SendErrorsToDatadog;
use Tests\TestCase;

/** Supervision Datadog : inactive sans clé, et jamais de donnée personnelle dans ce qui part. */
class DatadogTest extends TestCase
{
    use RefreshDatabase;

    public function test_nothing_is_added_without_configuration(): void
    {
        $this->get('/confidentialite')->assertOk()
            ->assertSee('outil de mesure d’audience', false)
            ->assertDontSee('Datadog')
            ->assertDontSee('dd-consent', false)
            ->assertDontSee('data-dd-choix', false);
    }

    public function test_browser_measurement_waits_for_consent_and_is_disclosed(): void
    {
        config(['datadog.rum.application_id' => 'app-test', 'datadog.rum.client_token' => 'pub-test']);

        $response = $this->get('/confidentialite?email=lea@exemple.fr')->assertOk()
            ->assertSee('Supervision technique (Datadog)')
            ->assertSee('seulement si vous l’acceptez', false)
            ->assertSee('Refuser')
            ->assertSee('data-dd-choix', false)
            ->assertSee("service: 'indeform-form-studio'", false)
            ->assertDontSee('@if', false)
            ->assertDontSee('aucun consentement n’est donc demandé', false);

        // Le script Datadog n'est jamais une balise de la page : il est ajouté après l'accord.
        $this->assertDoesNotMatchRegularExpression('/<script[^>]+datadog/', $response->getContent());
        $this->assertStringNotContainsString('lea@exemple.fr', $response->getContent());
        $this->assertStringContainsString("script-src 'self' https://www.datadoghq-browser-agent.com", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("connect-src 'self' https://browser-intake-datadoghq.eu", $response->headers->get('Content-Security-Policy'));
    }

    public function test_the_default_log_channel_is_wired(): void
    {
        $this->assertContains(SendErrorsToDatadog::class, config('logging.channels.'.config('logging.default').'.tap'));
        $this->assertSame('indeform-form-studio', config('datadog.service'));
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Monolog\Handler\NullHandler;
use Mowd\IndeformDatadog\SendErrorsToDatadog;
use RuntimeException;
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
            ->assertSee("service: 'indeform-compte'", false)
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
        $this->assertSame('indeform-compte', config('datadog.service'));
    }

    public function test_server_errors_are_sent_without_personal_data(): void
    {
        $this->enableLogs();
        Route::get('/test-erreur/{client}', function (string $client) {
            DB::select('select * from table_absente where email = ? and nom = \'Durand\'', [$client]);
        });

        $this->get('/test-erreur/lea@exemple.fr?jeton=secret')->assertStatus(500);

        $entry = $this->sent()[0];
        $this->assertSame('indeform-compte', $entry['service']);
        $this->assertSame('error', $entry['status']);
        $this->assertSame('/test-erreur/{client}', $entry['http']['route']);
        $this->assertSame(QueryException::class, $entry['error']['kind']);
        $this->assertStringContainsString('email = ? and nom = ?', $entry['message']);
        $this->assertStringContainsString('DatadogTest.php', $entry['error']['stack']);
        $this->assertNothingLeaks($entry, ['lea@', 'exemple.fr', 'secret', 'Durand', base_path()]);
    }

    public function test_messages_written_by_third_parties_are_withheld(): void
    {
        $this->enableLogs();

        report(new RuntimeException('Google : réunion « Bilan de Léa » refusée', 403));
        app()->terminate();

        $entry = $this->sent()[0];
        $this->assertStringContainsString('message non transmis, code 403', $entry['message']);
        $this->assertNothingLeaks($entry, ['Léa', 'Bilan']);
    }

    public function test_context_is_limited_to_known_keys(): void
    {
        $this->enableLogs();

        Log::error('Échec pour lea@exemple.fr sur https://exemple.fr/a?b=c, tél. 06 12 34 56 78', ['provider' => 'google', 'user_id' => 42, 'titre' => 'Bilan']);
        Log::warning('Sous le seuil');
        app()->terminate();

        $this->assertCount(1, $this->sent());
        $entry = $this->sent()[0];
        $this->assertSame(['provider' => 'google'], $entry['context']);
        $this->assertNothingLeaks($entry, ['lea@', 'exemple.fr', '06 12', 'Bilan', '42']);
    }

    public function test_an_unreachable_datadog_never_breaks_the_page(): void
    {
        $this->enableLogs();
        Http::swap(new Factory);
        Http::fake(fn () => throw new ConnectionException('délai dépassé'));
        Route::get('/test-erreur', fn () => Log::error('Panne') ?? 'ok');

        $journal = $this->phpErrorLog(fn () => $this->get('/test-erreur')->assertOk());

        $this->assertStringContainsString('Datadog : envoi impossible (ConnectionException)', $journal);
    }

    public function test_a_refusal_by_datadog_is_reported_in_the_php_log(): void
    {
        $this->enableLogs();
        Http::swap(new Factory);
        Http::fake(['http-intake.logs.datadoghq.eu/*' => Http::response(['errors' => ['Forbidden']], 403)]);
        Route::get('/test-erreur', fn () => Log::error('Panne chez Durand') ?? 'ok');

        $journal = $this->phpErrorLog(fn () => $this->get('/test-erreur')->assertOk());

        $this->assertStringContainsString('Datadog : envoi refusé (HTTP 403)', $journal);
        $this->assertStringNotContainsString('cle-test', $journal);
        $this->assertStringNotContainsString('Durand', $journal);
    }

    public function test_an_accepted_delivery_leaves_the_php_log_empty(): void
    {
        $this->enableLogs();

        $journal = $this->phpErrorLog(function () {
            Log::error('Panne');
            app()->terminate();
        });

        $this->assertCount(1, $this->sent());
        $this->assertSame('', $journal);
    }

    public function test_ip_addresses_are_masked_whatever_their_length(): void
    {
        $this->enableLogs();

        Log::error('Refus pour 8.8.8.8, puis 192.168.10.25.');
        app()->terminate();

        $this->assertSame('Refus pour [adresse IP], puis [adresse IP].', $this->sent()[0]['message']);
    }

    /** Active l'envoi sur un canal neuf, sans écrire dans le journal local. */
    private function enableLogs(): void
    {
        config(['datadog.api_key' => 'cle-test', 'logging.channels.test' => ['driver' => 'monolog', 'handler' => NullHandler::class, 'tap' => [SendErrorsToDatadog::class]]]);
        Log::setDefaultDriver('test');
        Http::fake(['http-intake.logs.datadoghq.eu/*' => Http::response([], 202)]);
    }

    /** Contenu écrit dans le journal d'erreurs de PHP pendant l'action. */
    private function phpErrorLog(callable $action): string
    {
        $file = tempnam(sys_get_temp_dir(), 'dd');
        $previous = ini_set('error_log', $file);
        try {
            $action();

            return (string) file_get_contents($file);
        } finally {
            ini_set('error_log', (string) $previous);
            unlink($file);
        }
    }

    /** @return list<array<string, mixed>> */
    private function sent(): array
    {
        return Http::recorded()->flatMap(function (array $pair) {
            $this->assertSame(['cle-test'], $pair[0]->header('DD-API-KEY'));

            return $pair[0]->data();
        })->all();
    }

    private function assertNothingLeaks(array $entry, array $secrets): void
    {
        // L'horodatage est un nombre : il peut contenir n'importe quels chiffres. Les lignes de code aussi.
        unset($entry['timestamp'], $entry['error']['stack']);
        $json = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
    }
}

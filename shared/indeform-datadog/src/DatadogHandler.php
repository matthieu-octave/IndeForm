<?php

namespace Mowd\IndeformDatadog;

use Illuminate\Support\Facades\Http;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Throwable;

/**
 * Envoie les erreurs à Datadog par HTTPS : l'hébergement mutualisé n'accueille pas l'agent Datadog.
 *
 * L'envoi est groupé après la réponse, avec un délai court. S'il échoue, l'erreur reste dans le
 * journal local et l'application continue : la supervision ne doit jamais casser une page.
 */
class DatadogHandler extends AbstractProcessingHandler
{
    private const BATCH = 50;

    /** @var list<array<string, mixed>> */
    private array $buffer = [];

    private bool $shutdownRegistered = false;

    public function __construct(int|string|Level $level = Level::Error)
    {
        parent::__construct($level);
    }

    protected function write(LogRecord $record): void
    {
        try {
            $this->buffer[] = $this->entry($record);
        } catch (Throwable) {
            return;
        }

        // Filet de sécurité pour les erreurs fatales, où « terminating » n'est pas appelé.
        if (! $this->shutdownRegistered) {
            $this->shutdownRegistered = true;
            register_shutdown_function(fn () => $this->flush());
        }
        if (count($this->buffer) >= self::BATCH) {
            $this->flush();
        }
    }

    public function flush(): void
    {
        if ($this->buffer === []) {
            return;
        }
        $entries = $this->buffer;
        $this->buffer = [];

        try {
            $response = Http::withHeaders(['DD-API-KEY' => config('datadog.api_key')])
                ->connectTimeout(1)->timeout(2)
                ->post('https://http-intake.logs.'.config('datadog.site').'/api/v2/logs', $entries);

            // Une clé invalide ne lève pas d'exception : sans cette trace, l'absence d'erreurs passerait inaperçue.
            if (! $response->successful()) {
                $this->report("envoi refusé (HTTP {$response->status()})");
            }
        } catch (Throwable $e) {
            $this->report('envoi impossible ('.class_basename($e).')');
        }
    }

    /** Journal d'erreurs de PHP, et non Log : cela rappellerait ce même gestionnaire. Ni clé, ni contenu. */
    private function report(string $problem): void
    {
        error_log('Datadog : '.$problem);
    }

    /** @return array<string, mixed> */
    private function entry(LogRecord $record): array
    {
        $exception = $record->context['exception'] ?? null;
        $error = $exception instanceof Throwable ? Redactor::exception($exception) : null;

        $tags = array_filter(['env' => config('datadog.env'), 'version' => config('datadog.version')]);

        return array_filter([
            'ddsource' => 'php',
            'service' => config('datadog.service'),
            'ddtags' => implode(',', array_map(fn ($key, $value) => $key.':'.$value, array_keys($tags), $tags)),
            'timestamp' => (int) $record->datetime->format('Uv'),
            'status' => strtolower($record->level->getName()),
            'message' => $error['message'] ?? Redactor::text($record->message),
            'error' => $error,
            'context' => Redactor::context($record->context),
            'http' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : [
                'method' => request()->method(),
                'route' => Datadog::viewName(),
            ],
        ]);
    }
}

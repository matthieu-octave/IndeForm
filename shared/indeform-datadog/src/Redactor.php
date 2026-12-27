<?php

namespace Mowd\IndeformDatadog;

use ErrorException;
use Illuminate\Database\QueryException;
use Illuminate\View\ViewException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Réduit une erreur à ce qui sert au diagnostic, sans donnée personnelle.
 *
 * Principe de liste blanche : le message d'une exception n'est transmis que si PHP ou le code l'a écrit.
 * Ceux des API (Google, Outlook), de la base (valeurs saisies) ou de l'e-mail (destinataires) ne le sont pas.
 */
class Redactor
{
    /** Clés de contexte transmises. Toute autre clé est ignorée. */
    private const CONTEXT = ['provider', 'type'];

    private const MAX_FRAMES = 30;

    /** @return array{kind: string, message: string, stack: string} */
    public static function exception(Throwable $e): array
    {
        // Une erreur dans une vue est enveloppée, avec le message d'origine : on repart de l'originale.
        while ($e instanceof ViewException && $e->getPrevious()) {
            $e = $e->getPrevious();
        }

        $lines = [self::location($e)];
        foreach (array_slice($e->getTrace(), 0, self::MAX_FRAMES) as $i => $frame) {
            // Jamais les arguments : ils contiennent les valeurs traitées.
            $lines[] = sprintf('#%d %s(%d): %s()', $i, self::path($frame['file'] ?? '[interne]'), $frame['line'] ?? 0,
                self::className($frame['class'] ?? '').($frame['type'] ?? '').$frame['function']);
        }
        for ($previous = $e->getPrevious(); $previous; $previous = $previous->getPrevious()) {
            $lines[] = 'Cause : '.self::location($previous);
        }

        return ['kind' => self::className($e::class), 'message' => self::message($e), 'stack' => implode("\n", $lines)];
    }

    public static function text(string $text): string
    {
        $text = preg_replace([
            '#\b[a-z][a-z0-9+.-]*://[^\s"\'<>]+#iu',
            '/[^\s@"\'<>:=(),;]+@[^\s@"\'<>:=(),;]+/u',
            '/\b\d{1,3}(?:\.\d{1,3}){3}\b/',
            '/\b(?=[\w-]*\d)[\w-]{20,}\b/u',
            '/\d(?:[ .-]?\d){5,}/u',
        ], ['[adresse web]', '[e-mail]', '[adresse IP]', '[jeton]', '[nombre]'], $text) ?? '[texte illisible]';

        return mb_substr(str_replace(base_path().DIRECTORY_SEPARATOR, '', $text), 0, 1000);
    }

    /** @return array<string, string> */
    public static function context(array $context): array
    {
        $kept = array_filter(array_intersect_key($context, array_flip(self::CONTEXT)), 'is_string');

        return array_map(self::text(...), $kept);
    }

    private static function message(Throwable $e): string
    {
        if ($e instanceof QueryException) {
            // La requête garde ses « ? » : les valeurs liées ne partent pas.
            return 'Erreur SQL '.self::text((string) $e->getCode()).' : '.self::sql($e->getSql());
        }
        if ($e instanceof \Error || $e instanceof ErrorException || $e instanceof HttpExceptionInterface) {
            return self::text($e->getMessage()) ?: self::className($e::class);
        }

        return self::className($e::class).' (message non transmis, code '.self::text((string) $e->getCode()).')';
    }

    /** Requête sans valeurs écrites en dur. */
    private static function sql(string $sql): string
    {
        return mb_substr(preg_replace(["/'(?:[^'\\\\]|''|\\\\.)*'/u", '/\b\d+\b/'], '?', $sql) ?? '[requête illisible]', 0, 1000);
    }

    private static function location(Throwable $e): string
    {
        return self::className($e::class).' dans '.self::path($e->getFile()).':'.$e->getLine();
    }

    /** Une classe anonyme porte le chemin complet de son fichier, après un octet nul. */
    private static function className(string $class): string
    {
        return explode("\0", $class)[0];
    }

    private static function path(string $file): string
    {
        return str_replace([base_path().DIRECTORY_SEPARATOR, dirname(base_path()).DIRECTORY_SEPARATOR], '', $file);
    }
}

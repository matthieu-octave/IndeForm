<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Recopie une base SQLite de Form'Pilot dans la base actuelle (MySQL après la bascule).
 *
 * Prérequis : la base cible est vide et migrée (php artisan migrate --force) avec le même code
 * que la source. Les identifiants sont conservés, les tables sont copiées dans l'ordre de leurs
 * clés étrangères, le tout dans une transaction : en cas d'erreur, rien n'est écrit.
 * Procédure complète : docs/migration-mysql.md.
 */
class TransferToMysql extends Command
{
    protected $signature = 'formpilot:transferer-sqlite
        {source : chemin du fichier SQLite à recopier}
        {--simulation : vérifie et compte sans rien écrire}';

    protected $description = 'Recopie les données d’une base SQLite de Form’Pilot dans la base actuelle (MySQL)';

    /** Tables techniques non recopiées : le cache et les sessions se reconstruisent seuls. */
    private const SKIPPED = ['migrations', 'cache', 'cache_locks', 'sessions'];

    private const SOURCE = 'formpilot_transfert_source';

    private const CHUNK = 500;

    public function handle(): int
    {
        $path = (string) $this->argument('source');
        if (! is_file($path) || ! is_readable($path)) {
            $this->error("Fichier SQLite introuvable ou illisible : {$path}");

            return self::FAILURE;
        }

        config(['database.connections.'.self::SOURCE => [
            'driver' => 'sqlite',
            'database' => realpath($path),
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]]);
        DB::purge(self::SOURCE);

        $source = DB::connection(self::SOURCE);
        $target = DB::connection();
        $this->line("Source : {$path} (SQLite)");
        $this->line('Cible  : '.$target->getDatabaseName().' ('.$target->getDriverName().')');

        try {
            if ($target->getDriverName() === 'sqlite' && realpath((string) $target->getDatabaseName()) === realpath($path)) {
                throw new RuntimeException('La source et la cible sont la même base : basculez d’abord le .env sur MySQL.');
            }
            $this->checkMigrations($source, $target);
            $tables = $this->orderedTables($source, $target);
            $this->checkTargetIsEmpty($target, $tables);

            $counts = [];
            foreach ($tables as $table) {
                $counts[$table] = $source->table($table)->count();
            }

            if ($this->option('simulation')) {
                $this->table(['Table', 'Lignes à recopier'], collect($counts)->map(fn ($n, $t) => [$t, $n])->values());
                $this->info('Simulation : tout est prêt, rien n’a été écrit.');

                return self::SUCCESS;
            }

            $target->transaction(function () use ($source, $target, $tables) {
                foreach ($tables as $table) {
                    $this->copy($source, $target, $table);
                }
            });

            $rows = [];
            $mismatch = false;
            foreach ($tables as $table) {
                $copied = $target->table($table)->count();
                $mismatch = $mismatch || $copied !== $counts[$table];
                $rows[] = [$table, $counts[$table], $copied, $copied === $counts[$table] ? 'OK' : 'ÉCART'];
            }
            $this->table(['Table', 'Source', 'Cible', ''], $rows);

            if ($mismatch) {
                $this->error('Des tables n’ont pas le même nombre de lignes : ne mettez pas en service, restaurez et recommencez.');

                return self::FAILURE;
            }
        } catch (\Throwable $e) {
            $this->error('Transfert interrompu, rien n’a été écrit : '.$e->getMessage());

            return self::FAILURE;
        } finally {
            DB::purge(self::SOURCE);
        }

        $this->info('Transfert terminé : toutes les tables ont le même nombre de lignes.');

        return self::SUCCESS;
    }

    /** Même code des deux côtés : sinon les colonnes ne correspondent pas. */
    private function checkMigrations(Connection $source, Connection $target): void
    {
        foreach (['source' => $source, 'cible' => $target] as $label => $connection) {
            if (! $connection->getSchemaBuilder()->hasTable('migrations')) {
                throw new RuntimeException("La base {$label} n’est pas migrée.");
            }
        }

        $done = fn (Connection $c) => $c->table('migrations')->orderBy('migration')->pluck('migration')->all();
        $missing = array_diff($done($source), $done($target));
        $extra = array_diff($done($target), $done($source));
        if ($missing !== [] || $extra !== []) {
            throw new RuntimeException('Migrations différentes entre source et cible'
                .($missing ? ' ; absentes de la cible : '.implode(', ', $missing) : '')
                .($extra ? ' ; absentes de la source (lancez php artisan migrate --force sur l’ancienne base) : '.implode(', ', $extra) : '')
                .'.');
        }
    }

    /**
     * Tables de la source, parents avant enfants (d'après les clés étrangères de la cible).
     *
     * @return list<string>
     */
    private function orderedTables(Connection $source, Connection $target): array
    {
        $schema = $target->getSchemaBuilder();
        $tables = collect($source->getSchemaBuilder()->getTableListing(schemaQualified: false))
            ->reject(fn (string $t) => in_array($t, self::SKIPPED, true) || str_starts_with($t, 'sqlite_'))
            ->values()->all();

        foreach ($tables as $table) {
            if (! $schema->hasTable($table)) {
                throw new RuntimeException("Table {$table} absente de la cible.");
            }
            $extra = array_diff($source->getSchemaBuilder()->getColumnListing($table), $schema->getColumnListing($table));
            if ($extra !== []) {
                throw new RuntimeException("Colonnes de {$table} absentes de la cible : ".implode(', ', $extra).'.');
            }
        }

        $parents = [];
        foreach ($tables as $table) {
            $parents[$table] = collect($schema->getForeignKeys($table))
                ->pluck('foreign_table')
                ->filter(fn ($t) => $t !== $table && in_array($t, $tables, true))
                ->unique()->values()->all();
        }

        $ordered = [];
        while ($parents !== []) {
            $ready = array_keys(array_filter($parents, fn ($deps) => array_diff($deps, $ordered) === []));
            if ($ready === []) {
                throw new RuntimeException('Clés étrangères circulaires entre : '.implode(', ', array_keys($parents)).'.');
            }
            sort($ready);
            foreach ($ready as $table) {
                $ordered[] = $table;
                unset($parents[$table]);
            }
        }

        return $ordered;
    }

    /** @param list<string> $tables */
    private function checkTargetIsEmpty(Connection $target, array $tables): void
    {
        $filled = array_values(array_filter($tables, fn ($t) => $target->table($t)->exists()));
        if ($filled !== []) {
            throw new RuntimeException('La base cible contient déjà des données ('.implode(', ', $filled).') : partez d’une base vide.');
        }
    }

    private function copy(Connection $source, Connection $target, string $table): void
    {
        $columns = $source->getSchemaBuilder()->getColumnListing($table);
        $order = in_array('id', $columns, true) ? 'id' : $columns[0];

        $batch = [];
        foreach ($source->table($table)->orderBy($order)->cursor() as $row) {
            $batch[] = (array) $row;
            if (count($batch) === self::CHUNK) {
                $target->table($table)->insert($batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            $target->table($table)->insert($batch);
        }
    }
}

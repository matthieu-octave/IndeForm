<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

/**
 * Sauvegarde de la base, cohérente même pendant l'utilisation, compressée, lisible par le seul propriétaire,
 * avec rotation.
 * - SQLite : VACUUM INTO lit un instantané (fichiers WAL compris) → formpilot-AAAA-MM-JJ_HHMMSS.sqlite.gz
 * - MySQL / MariaDB : mysqldump --single-transaction → formpilot-AAAA-MM-JJ_HHMMSS.sql.gz
 *   (restauration : gunzip -c FICHIER.sql.gz | mysql -u UTILISATEUR -p NOM_DE_LA_BASE)
 * Restauration : docs/deploiement-dev.md, section « Sauvegardes et restauration ».
 */
class BackupDatabase extends Command
{
    protected $signature = 'formpilot:sauvegarder {--dossier= : dossier de destination (par défaut BACKUP_DIR)} {--jours= : nombre de jours conservés (par défaut BACKUP_KEEP_DAYS)}';

    protected $description = 'Sauvegarde la base de Form’Pilot, SQLite ou MySQL (compressée, avec rotation)';

    public function handle(): int
    {
        $driver = DB::connection()->getDriverName();
        if (! in_array($driver, ['sqlite', 'mysql', 'mariadb'], true)) {
            $this->error("Base {$driver} non prise en charge : utilisez l’outil de l’hébergeur.");

            return self::FAILURE;
        }

        $dir = rtrim((string) ($this->option('dossier') ?: config('formpilot.backup.dir')), '/');
        $keepDays = max(1, (int) ($this->option('jours') ?: config('formpilot.backup.keep_days')));
        if ($dir === '') {
            $this->error('Dossier de sauvegarde inconnu : renseignez BACKUP_DIR.');

            return self::FAILURE;
        }
        if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            $this->error("Impossible de créer {$dir}.");

            return self::FAILURE;
        }
        @chmod($dir, 0700);

        $stamp = now()->format('Y-m-d_His');
        $raw = "{$dir}/formpilot-{$stamp}.".($driver === 'sqlite' ? 'sqlite' : 'sql');
        $target = $raw.'.gz';

        try {
            if ($driver === 'sqlite') {
                DB::statement('VACUUM INTO ?', [$raw]);
            } else {
                $this->dumpMysql($raw);
            }
            $this->compress($raw, $target);
        } catch (\Throwable $e) {
            @unlink($raw);
            @unlink($target);
            $this->error('Sauvegarde échouée : '.$e->getMessage());

            return self::FAILURE;
        }
        @unlink($raw);
        @chmod($target, 0600);

        $removed = 0;
        foreach ([...glob("{$dir}/formpilot-*.sqlite.gz") ?: [], ...glob("{$dir}/formpilot-*.sql.gz") ?: []] as $file) {
            if ($file !== $target && filemtime($file) < now()->subDays($keepDays)->getTimestamp()) {
                $removed += (int) @unlink($file);
            }
        }

        $size = round(filesize($target) / 1024);
        $this->info(now()->format('Y-m-d H:i:s')." sauvegarde OK : {$target} ({$size} Ko, {$removed} ancienne(s) supprimée(s))");

        return self::SUCCESS;
    }

    /**
     * mysqldump avec identifiants dans un fichier temporaire privé : le mot de passe n'apparaît pas
     * dans la liste des processus.
     */
    private function dumpMysql(string $target): void
    {
        $config = DB::connection()->getConfig();
        $cnf = tempnam(sys_get_temp_dir(), 'fpdump');
        if ($cnf === false) {
            throw new \RuntimeException('fichier temporaire impossible');
        }
        chmod($cnf, 0600);
        $quote = fn ($value) => '"'.addcslashes((string) $value, '"\\').'"';
        $lines = ['[client]', 'user='.$quote($config['username'] ?? ''), 'password='.$quote($config['password'] ?? '')];
        if (filled($config['unix_socket'] ?? null)) {
            $lines[] = 'socket='.$quote($config['unix_socket']);
        } else {
            $lines[] = 'host='.$quote($config['host'] ?? '127.0.0.1');
            $lines[] = 'port='.(int) ($config['port'] ?? 3306);
        }
        file_put_contents($cnf, implode("\n", $lines)."\n");

        try {
            $binary = (string) config('formpilot.backup.mysqldump', 'mysqldump');
            $process = new Process([
                $binary, '--defaults-extra-file='.$cnf, '--single-transaction', '--quick', '--no-tablespaces',
                '--default-character-set=utf8mb4', '--result-file='.$target, (string) $config['database'],
            ]);
            $process->setTimeout(600)->run();
            if (! $process->isSuccessful()) {
                throw new \RuntimeException(trim($process->getErrorOutput()) ?: 'mysqldump a échoué');
            }
            chmod($target, 0600);
        } finally {
            @unlink($cnf);
        }
    }

    private function compress(string $source, string $target): void
    {
        $in = fopen($source, 'rb');
        $out = gzopen($target, 'wb9');
        if (! $in || ! $out) {
            throw new \RuntimeException('fichier temporaire illisible');
        }
        while (! feof($in)) {
            gzwrite($out, (string) fread($in, 1 << 20));
        }
        fclose($in);
        gzclose($out);
    }
}

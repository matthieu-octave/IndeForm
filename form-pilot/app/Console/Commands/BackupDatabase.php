<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sauvegarde de la base SQLite, cohérente même pendant l'utilisation (VACUUM INTO lit un instantané,
 * fichiers WAL compris), compressée, lisible par le seul propriétaire, avec rotation.
 * Restauration : docs/deploiement-dev.md, section « Sauvegardes et restauration ».
 */
class BackupDatabase extends Command
{
    protected $signature = 'formpilot:sauvegarder {--dossier= : dossier de destination (par défaut BACKUP_DIR)} {--jours= : nombre de jours conservés (par défaut BACKUP_KEEP_DAYS)}';

    protected $description = 'Sauvegarde la base SQLite de Form’Pilot (compressée, avec rotation)';

    public function handle(): int
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->error('Cette commande ne sauvegarde que SQLite. Utilisez l’outil de l’hébergeur pour une autre base.');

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
        $raw = "{$dir}/formpilot-{$stamp}.sqlite";
        $target = $raw.'.gz';

        try {
            DB::statement('VACUUM INTO ?', [$raw]);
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
        foreach (glob("{$dir}/formpilot-*.sqlite.gz") ?: [] as $file) {
            if ($file !== $target && filemtime($file) < now()->subDays($keepDays)->getTimestamp()) {
                $removed += (int) @unlink($file);
            }
        }

        $size = round(filesize($target) / 1024);
        $this->info(now()->format('Y-m-d H:i:s')." sauvegarde OK : {$target} ({$size} Ko, {$removed} ancienne(s) supprimée(s))");

        return self::SUCCESS;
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

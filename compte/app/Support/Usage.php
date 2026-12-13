<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;

/** Indicateurs de consommation des ressources (console d'administration). */
class Usage
{
    /** Taille de la base du Compte, en octets (MySQL / MariaDB, PostgreSQL ou SQLite). */
    public static function databaseBytes(): ?int
    {
        try {
            $connection = DB::connection();
            if (in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
                return (int) DB::selectOne(
                    'select coalesce(sum(data_length + index_length), 0) as size from information_schema.tables where table_schema = ?',
                    [$connection->getDatabaseName()],
                )->size;
            }
            if ($connection->getDriverName() === 'pgsql') {
                // Seulement le ou les schémas du Compte (search_path), pas toute la base partagée avec les modules.
                return (int) DB::selectOne(
                    'select coalesce(sum(pg_total_relation_size(c.oid)), 0) as size from pg_class c '
                    .'join pg_namespace n on n.oid = c.relnamespace '
                    ."where c.relkind in ('r', 'm', 'p') and n.nspname = any(current_schemas(false))",
                )->size;
            }
            $file = $connection->getDatabaseName();

            return is_file($file) ? filesize($file) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Espace occupé par les sauvegardes nocturnes (backup.sh), en octets. */
    public static function backupsBytes(): ?int
    {
        $dir = config('compte.backup_dir');
        if (! $dir || ! is_dir($dir)) {
            return null;
        }
        $total = 0;
        foreach (glob(rtrim($dir, '/').'/*.sql.gz') ?: [] as $file) {
            $total += filesize($file);
        }

        return $total;
    }

    /** Nombre de connexions par utilisateur sur les N derniers jours. */
    public static function loginsSince(int $days = 30): array
    {
        return AuditLog::where('action', 'login')->where('created_at', '>=', now()->subDays($days))
            ->selectRaw('user_id, count(*) as total')->groupBy('user_id')->pluck('total', 'user_id')->all();
    }

    public static function human(?int $bytes): string
    {
        return $bytes === null ? 'inconnu' : Number::fileSize($bytes, precision: 1);
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'clients', 'interventions', 'invoices', 'invoice_lines',
        'business_profiles', 'calendar_connections', 'calendar_sync_runs',
    ];

    public function up(): void
    {
        $migrate = function () {
            $owner = $this->legacyOwner();

            foreach (self::TABLES as $name) {
                Schema::table($name, fn (Blueprint $table) => $table->foreignId('user_id')->nullable());
                if ($owner !== null) {
                    DB::table($name)->update(['user_id' => $owner]);
                }

                Schema::table($name, function (Blueprint $table) use ($name) {
                    $table->unsignedBigInteger('user_id')->nullable(false)->change();
                    $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();

                    match ($name) {
                        'business_profiles' => $table->unique('user_id'),
                        'calendar_connections' => $table->unique(['user_id', 'provider']),
                        default => $table->index('user_id'),
                    };

                    if (in_array($name, ['clients', 'interventions', 'invoices'], true)) {
                        $table->unique(['user_id', 'id']);
                    }
                });
            }

            Schema::table('calendar_connections', fn (Blueprint $table) => $table->dropUnique(['provider']));
            Schema::table('interventions', function (Blueprint $table) {
                $table->dropUnique(['source', 'external_id']);
                $table->unique(['user_id', 'source', 'external_id'], 'interventions_user_source_event_unique');
                $table->foreign(['user_id', 'client_id'])->references(['user_id', 'id'])->on('clients')->restrictOnDelete();
            });
            Schema::table('invoices', function (Blueprint $table) {
                $table->dropUnique(['number']);
                $table->unique(['user_id', 'number']);
                $table->foreign(['user_id', 'client_id'])->references(['user_id', 'id'])->on('clients')->restrictOnDelete();
            });
            Schema::table('invoice_lines', function (Blueprint $table) {
                $table->foreign(['user_id', 'invoice_id'])->references(['user_id', 'id'])->on('invoices')->cascadeOnDelete();
                $table->foreign(['user_id', 'intervention_id'])->references(['user_id', 'id'])->on('interventions')->restrictOnDelete();
            });
        };

        if (DB::getDriverName() === 'sqlite') {
            // Laravel must rebuild some tables. Suspend FK enforcement before the transaction.
            Schema::withoutForeignKeyConstraints(fn () => DB::transaction(function () use ($migrate) {
                $migrate();
                if (DB::select('PRAGMA foreign_key_check') !== []) {
                    throw new RuntimeException('La migration laisserait des relations invalides.');
                }
            }));

            return;
        }

        $migrate();
    }

    private function legacyOwner(): ?int
    {
        $hasData = collect([...self::TABLES, 'calendar_conflicts'])->contains(fn (string $table) => DB::table($table)->exists());
        if (! $hasData) {
            return null;
        }

        $email = config('formpilot.legacy_owner_email');
        $users = DB::table('users');
        if (filled($email)) {
            $users->where('email', strtolower(trim($email)));
        }

        $ids = $users->limit(2)->pluck('id');
        if ($ids->count() !== 1) {
            throw new RuntimeException('Données existantes : créez le compte propriétaire si nécessaire et indiquez son adresse dans FORMPILOT_LEGACY_OWNER_EMAIL si plusieurs comptes existent.');
        }

        return (int) $ids->sole();
    }

    public function down(): void
    {
        throw new RuntimeException('Restaurer la sauvegarde antérieure pour revenir au modèle mono-compte.');
    }
};

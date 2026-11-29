<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Connexion unique Indé'Form : chaque compte et chaque espace reçoit l'UUID du Compte Indé'Form
 * (renseigné ici pour l'existant, puis repris à l'identique par compte:import-studio).
 * Le mot de passe devient facultatif : il ne sert plus qu'en AUTH_MODE=local (retour arrière).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->unique()->after('id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->unique()->after('id');
            $table->string('password')->nullable()->change();
            $table->text('indeform_access_token')->nullable();
            $table->text('indeform_refresh_token')->nullable();
            $table->timestamp('indeform_token_expires_at')->nullable();
        });

        foreach (['workspaces', 'users'] as $table) {
            DB::table($table)->whereNull('uuid')->orderBy('id')->pluck('id')->each(
                fn ($id) => DB::table($table)->where('id', $id)->update(['uuid' => (string) Str::uuid7()])
            );
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropColumn(['uuid', 'indeform_access_token', 'indeform_refresh_token', 'indeform_token_expires_at']);
        });
        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropColumn('uuid');
        });
    }
};

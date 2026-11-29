<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Connexion unique Indé'Form : identifiant du compte sur le Compte Indé'Form (rapprochement par UUID,
 * jamais par e-mail) et jetons OAuth chiffrés. Vide tant que le compte n'est pas relié.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->unique()->after('id');
            $table->text('indeform_access_token')->nullable();
            $table->text('indeform_refresh_token')->nullable();
            $table->timestamp('indeform_token_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropColumn(['uuid', 'indeform_access_token', 'indeform_refresh_token', 'indeform_token_expires_at']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Catalogue des modules de la suite (sert au tableau de bord et, au lot B, aux clients OAuth).
        Schema::create('modules', function (Blueprint $table) {
            $table->string('code', 20)->primary();
            $table->string('name');
            $table->string('tagline')->nullable();
            $table->string('base_url')->nullable();
            $table->boolean('is_available')->default(false); // false = « bientôt »
            $table->boolean('is_public')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('oauth_client_id')->nullable();
            $table->timestamps();
        });

        // Droits : la seule source de vérité. Une ligne par module et par espace.
        Schema::create('workspace_modules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('module_code', 20);
            $table->foreign('module_code')->references('code')->on('modules')->cascadeOnUpdate();
            $table->string('status', 20)->default('active'); // trial, active, grace, suspended, cancelled
            $table->string('source', 20)->default('manual'); // manual, beta, trial, subscription
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'module_code']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable()->after('last_login_at');
            $table->text('admin_note')->nullable()->after('suspended_at');
        });

        $now = now();
        DB::table('modules')->insert([
            ['code' => 'pilot', 'name' => 'Form’Pilot', 'tagline' => 'Organismes, missions, planning, heures et préparation de la facturation.', 'base_url' => 'https://pilot-indeform.mowd.fr', 'is_available' => true, 'position' => 1],
            ['code' => 'studio', 'name' => 'Form’Studio', 'tagline' => 'Préparation des formations : modules, séances, déroulés et supports.', 'base_url' => 'https://studio-indeform.mowd.fr', 'is_available' => true, 'position' => 2],
            ['code' => 'stats', 'name' => 'Form’Stats', 'tagline' => 'Activité de l’année, chiffre d’affaires prévisionnel, facturé et encaissé, récapitulatifs URSSAF.', 'base_url' => null, 'is_available' => false, 'position' => 3],
            ['code' => 'quali', 'name' => 'Form’Quali', 'tagline' => 'Émargement, évaluations, attestations et preuves Qualiopi.', 'base_url' => null, 'is_available' => false, 'position' => 4],
            ['code' => 'connect', 'name' => 'Form’Connect', 'tagline' => 'Connexions à Google Agenda, Outlook et autres outils.', 'base_url' => null, 'is_available' => false, 'position' => 5],
        ]);
        DB::table('modules')->update(['created_at' => $now, 'updated_at' => $now, 'is_public' => true]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['suspended_at', 'admin_note']);
        });
        Schema::dropIfExists('workspace_modules');
        Schema::dropIfExists('modules');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            // Pause méridienne propre au client ; vide = pause du Profil de l'entreprise.
            $table->string('lunch_break_start', 5)->nullable();
            $table->string('lunch_break_end', 5)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn(['lunch_break_start', 'lunch_break_end']));
    }
};

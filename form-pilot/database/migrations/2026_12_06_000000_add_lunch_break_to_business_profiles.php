<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_profiles', function (Blueprint $table) {
            // Pause méridienne déduite des créneaux qui l'englobent ; vide = aucune pause.
            $table->string('lunch_break_start', 5)->nullable()->default('12:00');
            $table->string('lunch_break_end', 5)->nullable()->default('13:00');
        });
    }

    public function down(): void
    {
        Schema::table('business_profiles', fn (Blueprint $table) => $table->dropColumn(['lunch_break_start', 'lunch_break_end']));
    }
};

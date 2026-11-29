<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interventions', function (Blueprint $table) {
            // Retirée de l'agenda ou exclue : la publication par période ne la renvoie pas.
            $table->boolean('publish_excluded')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('interventions', fn (Blueprint $table) => $table->dropColumn('publish_excluded'));
    }
};

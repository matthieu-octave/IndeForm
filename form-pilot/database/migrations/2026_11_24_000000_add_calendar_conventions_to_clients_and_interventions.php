<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('calendar_name')->nullable();
            $table->boolean('module_reference_required')->default(false);
        });

        Schema::table('interventions', function (Blueprint $table) {
            $table->string('group_name')->nullable();
            $table->string('module_reference')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('interventions', function (Blueprint $table) {
            $table->dropColumn(['group_name', 'module_reference']);
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn(['calendar_name', 'module_reference_required']);
        });
    }
};

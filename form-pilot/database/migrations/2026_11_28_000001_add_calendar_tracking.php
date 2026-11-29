<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_connections', function (Blueprint $table) {
            $table->string('account_key')->nullable();
            $table->boolean('auto_import')->default(false);
        });

        Schema::table('interventions', function (Blueprint $table) {
            $table->string('calendar_key')->nullable()->index();
            $table->text('calendar_event_id')->nullable();
            $table->text('calendar_version')->nullable();
            $table->boolean('calendar_owned')->default(false);
            $table->uuid('calendar_publish_id')->nullable()->unique();
        });

        Schema::create('calendar_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->string('provider');
            $table->date('from');
            $table->date('to');
            $table->boolean('publishes');
            $table->string('status');
            $table->json('summary')->nullable();
            $table->json('entries')->nullable();
            $table->timestamps();
        });

        Schema::create('calendar_conflicts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('intervention_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('provider');
            $table->string('calendar_key');
            $table->string('reason');
            $table->json('event')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_conflicts');
        Schema::dropIfExists('calendar_sync_runs');

        Schema::table('interventions', function (Blueprint $table) {
            $table->dropIndex(['calendar_key']);
            $table->dropUnique(['calendar_publish_id']);
            $table->dropColumn(['calendar_key', 'calendar_event_id', 'calendar_version', 'calendar_owned', 'calendar_publish_id']);
        });

        Schema::table('calendar_connections', fn (Blueprint $table) => $table->dropColumn(['account_key', 'auto_import']));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Journal d'événements lu par les modules (spec § 5.4), conservé 30 jours. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id(); // curseur croissant
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('workspace_id')->nullable()->index();
            $table->string('type', 50);
            $table->uuid('subject_uuid')->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};

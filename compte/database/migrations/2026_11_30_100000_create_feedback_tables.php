<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Messagerie de la bêta : un retour (bug, suggestion, question) et le fil d'échanges qui le suit. */
    public function up(): void
    {
        Schema::create('feedback', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);            // bug, idea, question
            $table->string('module', 20);          // pilot, studio, compte
            $table->string('severity', 20);        // blocking, major, minor
            $table->string('frequency', 20)->nullable(); // always, sometimes, once (bugs)
            $table->string('subject', 150);
            $table->text('context')->nullable();   // ce que faisait la personne
            $table->text('description');           // ce qui s'est passé, ou l'idée / la question
            $table->text('expected')->nullable();  // ce qui était attendu
            $table->string('page_url', 2000)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('screenshot_path')->nullable();
            $table->string('status', 20)->default('new')->index(); // new, acknowledged, handled, resolved
            $table->boolean('unread_by_admin')->default(true)->index();
            $table->boolean('unread_by_user')->default(false);
            $table->timestamp('last_activity_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('feedback_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feedback_id')->constrained('feedback')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('from_admin')->default(false);
            $table->string('type', 20)->default('message'); // message, status
            $table->text('body');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_messages');
        Schema::dropIfExists('feedback');
    }
};

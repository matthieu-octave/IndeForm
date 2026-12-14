<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('legal_name', 160)->nullable();
            $table->string('siret', 14)->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('vat_number', 32)->nullable();
            $table->timestamps();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->date('issued_on')->nullable();
            $table->date('paid_on')->nullable();
            $table->json('billing_snapshot')->nullable();
            $table->unsignedTinyInteger('draft_slot')->nullable()->default(1);
        });
        DB::table('invoices')->where('status', '!=', 'draft')->update(['draft_slot' => null]);
        Schema::table('invoices', function (Blueprint $table) {
            // Nouvel index d'abord : sous MySQL, la clé étrangère client_id a besoin d'un index qui commence par client_id.
            $table->unique(['client_id', 'period', 'draft_slot']);
            $table->dropUnique(['client_id', 'period']);
        });
        Schema::table('invoice_lines', fn (Blueprint $table) => $table->json('planning_snapshot')->nullable());
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->unique(['client_id', 'period']);
            $table->dropUnique(['client_id', 'period', 'draft_slot']);
            $table->dropColumn(['issued_on', 'paid_on', 'billing_snapshot', 'draft_slot']);
        });
        Schema::table('invoice_lines', fn (Blueprint $table) => $table->dropColumn('planning_snapshot'));
        Schema::dropIfExists('business_profiles');
    }
};

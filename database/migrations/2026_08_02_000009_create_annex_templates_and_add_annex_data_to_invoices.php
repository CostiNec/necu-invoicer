<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('annex_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('number_prefix', 30);
            $table->string('contract_number')->nullable();
            $table->date('contract_date')->nullable();
            $table->string('provider_name');
            $table->string('beneficiary_name');
            $table->unsignedSmallInteger('payment_terms_days')->default(5);
            $table->unsignedTinyInteger('copies')->default(2);
            $table->json('default_tasks');
            $table->timestamps();
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->foreignId('annex_template_id')->nullable()->after('invoice_template_id')->constrained()->nullOnDelete();
            $table->boolean('annex_enabled')->default(false)->after('lower_annotation');
            $table->string('annex_number')->nullable()->after('annex_enabled');
            $table->date('annex_date')->nullable()->after('annex_number');
            $table->json('annex_tasks')->nullable()->after('annex_date');
            $table->json('annex_template_snapshot')->nullable()->after('annex_tasks');
            $table->timestamp('annex_reviewed_at')->nullable()->after('annex_template_snapshot');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('annex_template_id');
            $table->dropColumn([
                'annex_enabled',
                'annex_number',
                'annex_date',
                'annex_tasks',
                'annex_template_snapshot',
                'annex_reviewed_at',
            ]);
        });

        Schema::dropIfExists('annex_templates');
    }
};

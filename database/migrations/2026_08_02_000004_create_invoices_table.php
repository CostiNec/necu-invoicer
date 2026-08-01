<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_template_id')->nullable()->constrained()->nullOnDelete();
            $table->string('factureaza_invoice_id')->nullable()->index();
            $table->string('status')->default('draft')->index();
            $table->date('document_date');
            $table->string('currency', 3);
            $table->string('factureaza_series_id');
            $table->string('vat_type');
            $table->string('description');
            $table->string('unit');
            $table->decimal('quantity', 12, 3);
            $table->decimal('amount', 15, 2);
            $table->decimal('vat_rate', 5, 2);
            $table->string('product_code')->nullable();
            $table->unsignedSmallInteger('due_days')->nullable();
            $table->text('upper_annotation')->nullable();
            $table->text('lower_annotation')->nullable();
            $table->string('annex_path')->nullable();
            $table->string('annex_original_name')->nullable();
            $table->boolean('send_email_requested')->default(false);
            $table->text('submission_error')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};

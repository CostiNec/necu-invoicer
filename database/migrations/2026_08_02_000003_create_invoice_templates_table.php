<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('currency', 3)->default('RON');
            $table->string('factureaza_series_id');
            $table->string('vat_type')->default('2');
            $table->string('description');
            $table->string('unit')->default('buc');
            $table->decimal('quantity', 12, 3)->default(1);
            $table->decimal('vat_rate', 5, 2)->default(21);
            $table->string('product_code')->nullable();
            $table->unsignedSmallInteger('due_days')->nullable();
            $table->text('upper_annotation')->nullable();
            $table->text('lower_annotation')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_templates');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->string('annex_unsigned_pdf_path')->nullable()->after('annex_reviewed_at');
            $table->string('annex_unsigned_pdf_hash', 64)->nullable()->after('annex_unsigned_pdf_path');
            $table->string('annex_signed_pdf_path')->nullable()->after('annex_unsigned_pdf_hash');
            $table->string('annex_signed_pdf_original_name')->nullable()->after('annex_signed_pdf_path');
            $table->string('annex_signature_status')->default('unsigned')->after('annex_signed_pdf_original_name');
            $table->string('annex_signature_provider')->nullable()->after('annex_signature_status');
            $table->string('annex_signer_name')->nullable()->after('annex_signature_provider');
            $table->string('annex_signer_serial')->nullable()->after('annex_signer_name');
            $table->text('annex_certificate_issuer')->nullable()->after('annex_signer_serial');
            $table->timestamp('annex_certificate_valid_from')->nullable()->after('annex_certificate_issuer');
            $table->timestamp('annex_certificate_valid_to')->nullable()->after('annex_certificate_valid_from');
            $table->timestamp('annex_signature_verified_at')->nullable()->after('annex_certificate_valid_to');
            $table->text('annex_signature_error')->nullable()->after('annex_signature_verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropColumn([
                'annex_unsigned_pdf_path',
                'annex_unsigned_pdf_hash',
                'annex_signed_pdf_path',
                'annex_signed_pdf_original_name',
                'annex_signature_status',
                'annex_signature_provider',
                'annex_signer_name',
                'annex_signer_serial',
                'annex_certificate_issuer',
                'annex_certificate_valid_from',
                'annex_certificate_valid_to',
                'annex_signature_verified_at',
                'annex_signature_error',
            ]);
        });
    }
};

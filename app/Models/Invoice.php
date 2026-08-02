<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'company_id',
    'invoice_template_id',
    'annex_template_id',
    'factureaza_invoice_id',
    'status',
    'document_date',
    'currency',
    'factureaza_series_id',
    'vat_type',
    'description',
    'unit',
    'quantity',
    'amount',
    'vat_rate',
    'product_code',
    'due_days',
    'upper_annotation',
    'lower_annotation',
    'annex_enabled',
    'annex_number',
    'annex_date',
    'annex_tasks',
    'annex_template_snapshot',
    'annex_reviewed_at',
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
    'annex_path',
    'annex_original_name',
    'send_email_requested',
    'submission_error',
    'submitted_at',
    'emitted_at',
    'spv_transaction',
    'spv_status',
    'spv_submission_index',
    'spv_submitted_at',
])]
class Invoice extends Model
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function invoiceTemplate(): BelongsTo
    {
        return $this->belongsTo(InvoiceTemplate::class);
    }

    public function annexTemplate(): BelongsTo
    {
        return $this->belongsTo(AnnexTemplate::class);
    }

    public function annexSubtotal(): float
    {
        return round((float) $this->amount * (float) $this->quantity, 2);
    }

    protected function casts(): array
    {
        return [
            'document_date' => 'date',
            'quantity' => 'decimal:3',
            'amount' => 'decimal:2',
            'vat_rate' => 'decimal:2',
            'annex_enabled' => 'boolean',
            'annex_date' => 'date',
            'annex_tasks' => 'array',
            'annex_template_snapshot' => 'array',
            'annex_reviewed_at' => 'datetime',
            'annex_certificate_valid_from' => 'datetime',
            'annex_certificate_valid_to' => 'datetime',
            'annex_signature_verified_at' => 'datetime',
            'send_email_requested' => 'boolean',
            'submitted_at' => 'datetime',
            'emitted_at' => 'datetime',
            'spv_submitted_at' => 'datetime',
        ];
    }
}

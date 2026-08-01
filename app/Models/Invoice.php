<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'company_id',
    'invoice_template_id',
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

    protected function casts(): array
    {
        return [
            'document_date' => 'date',
            'quantity' => 'decimal:3',
            'amount' => 'decimal:2',
            'vat_rate' => 'decimal:2',
            'send_email_requested' => 'boolean',
            'submitted_at' => 'datetime',
            'emitted_at' => 'datetime',
            'spv_submitted_at' => 'datetime',
        ];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'company_id',
    'currency',
    'factureaza_series_id',
    'vat_type',
    'description',
    'unit',
    'quantity',
    'vat_rate',
    'product_code',
    'due_days',
    'upper_annotation',
    'lower_annotation',
])]
class InvoiceTemplate extends Model
{
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'vat_rate' => 'decimal:2',
        ];
    }
}

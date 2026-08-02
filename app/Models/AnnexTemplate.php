<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'company_id',
    'number_prefix',
    'contract_number',
    'contract_date',
    'provider_name',
    'beneficiary_name',
    'payment_terms_days',
    'copies',
])]
class AnnexTemplate extends Model
{
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'contract_date' => 'date',
        ];
    }
}

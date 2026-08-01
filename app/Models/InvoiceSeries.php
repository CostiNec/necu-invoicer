<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'factureaza_series_id',
    'prefix',
    'year',
    'separator',
    'counter_current',
    'synced_at',
])]
class InvoiceSeries extends Model
{
    protected $table = 'invoice_series';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        $name = collect([$this->prefix, $this->year])->filter()->implode(' · ');
        $next = $this->counter_current === null ? null : 'next #'.($this->counter_current + 1);

        return collect([$name ?: $this->factureaza_series_id, $next])->filter()->implode(' · ');
    }

    protected function casts(): array
    {
        return [
            'counter_current' => 'integer',
            'synced_at' => 'datetime',
        ];
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->swapStandardAndWithoutVatModes();
    }

    public function down(): void
    {
        $this->swapStandardAndWithoutVatModes();
    }

    private function swapStandardAndWithoutVatModes(): void
    {
        foreach (['invoice_templates', 'invoices'] as $table) {
            DB::table($table)->where('vat_type', '1')->update(['vat_type' => '__vat_mode_swap__']);
            DB::table($table)->where('vat_type', '2')->update(['vat_type' => '1']);
            DB::table($table)->where('vat_type', '__vat_mode_swap__')->update(['vat_type' => '2']);
        }
    }
};

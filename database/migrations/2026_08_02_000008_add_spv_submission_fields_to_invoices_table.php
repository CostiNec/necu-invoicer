<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->text('spv_transaction')->nullable()->after('emitted_at');
            $table->string('spv_status')->nullable()->after('spv_transaction');
            $table->string('spv_submission_index')->nullable()->after('spv_status');
            $table->timestamp('spv_submitted_at')->nullable()->after('spv_submission_index');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropColumn([
                'spv_transaction',
                'spv_status',
                'spv_submission_index',
                'spv_submitted_at',
            ]);
        });
    }
};

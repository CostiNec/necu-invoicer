<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('annex_templates', function (Blueprint $table): void {
            $table->dropColumn('default_tasks');
        });
    }

    public function down(): void
    {
        Schema::table('annex_templates', function (Blueprint $table): void {
            $table->json('default_tasks')->nullable();
        });
    }
};

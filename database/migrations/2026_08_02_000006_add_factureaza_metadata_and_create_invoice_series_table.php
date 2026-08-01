<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->string('email')->nullable()->after('factureaza_client_id');
            $table->string('uid')->nullable()->after('email');
            $table->timestamp('synced_at')->nullable()->after('uid');
        });

        Schema::create('invoice_series', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('factureaza_series_id');
            $table->string('prefix')->nullable();
            $table->string('year')->nullable();
            $table->string('separator')->nullable();
            $table->unsignedBigInteger('counter_current')->nullable();
            $table->timestamp('synced_at');
            $table->timestamps();

            $table->unique(['user_id', 'factureaza_series_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_series');

        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn(['email', 'uid', 'synced_at']);
        });
    }
};

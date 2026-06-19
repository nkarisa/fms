<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Accounting periods (typically months) within a fiscal year. A journal posts
 * into exactly one period, which must be open.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fiscal_year_id')->constrained()->cascadeOnDelete();
            $table->string('name');                 // e.g. 2026-06
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status')->default('open'); // open|closed
            $table->timestamps();

            $table->unique(['fiscal_year_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_periods');
    }
};

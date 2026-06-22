<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-period depreciation charge for an asset. The unique (asset, period_date)
 * key makes a depreciation run idempotent — a period cannot be charged twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('depreciation_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->date('period_date');                // first day of the charged period
            $table->decimal('amount', 18, 2);
            $table->foreignId('journal_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['asset_id', 'period_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('depreciation_entries');
    }
};

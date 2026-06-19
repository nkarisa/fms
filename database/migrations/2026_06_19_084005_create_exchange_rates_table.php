<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Effective-dated exchange rates against the USD base. Supports transaction,
 * average/period and closing rates for IPSAS 4 translation. Rates come from a
 * manual or import source (FR-FX-3) and are never mutated once published.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->char('base_currency_code', 3)->default('USD');
            $table->char('quote_currency_code', 3);
            $table->string('rate_type')->default('transaction'); // transaction | average | closing
            $table->decimal('rate', 18, 8);                      // 1 base = rate * quote
            $table->date('effective_date');
            $table->string('source')->default('manual');         // manual | <provider key>
            $table->timestamp('fetched_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('base_currency_code')->references('code')->on('currencies');
            $table->foreign('quote_currency_code')->references('code')->on('currencies');
            $table->unique(
                ['base_currency_code', 'quote_currency_code', 'rate_type', 'effective_date'],
                'exchange_rates_unique_point',
            );
            $table->index(['quote_currency_code', 'rate_type', 'effective_date'], 'exchange_rates_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
    }
};

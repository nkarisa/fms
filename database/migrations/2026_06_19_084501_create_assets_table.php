<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fixed-asset register (per entity). It is a sub-ledger: it tracks accumulated
 * depreciation and net book value, while the GL postings flow through the
 * approval-gated PostJournal engine. Amounts are in the entity's currency.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('category')->nullable();

            // GL accounts the asset posts to.
            $table->foreignId('asset_account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('depreciation_expense_account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('accumulated_depreciation_account_id')->constrained('accounts')->restrictOnDelete();

            $table->foreignId('cost_center_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('fund_id')->nullable()->constrained()->nullOnDelete();

            $table->date('acquisition_date');
            $table->decimal('cost', 18, 2);
            $table->decimal('residual_value', 18, 2)->default(0);
            $table->decimal('accumulated_depreciation', 18, 2)->default(0);

            $table->string('depreciation_method')->default('straight_line'); // straight_line | reducing_balance
            $table->unsignedInteger('useful_life_months')->nullable();       // straight-line
            $table->decimal('reducing_balance_rate', 9, 6)->nullable();      // annual rate, reducing balance

            $table->string('status')->default('active'); // active | disposed
            $table->date('disposed_on')->nullable();
            $table->timestamps();

            $table->unique(['entity_id', 'code']);
            $table->index(['entity_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assets');
    }
};

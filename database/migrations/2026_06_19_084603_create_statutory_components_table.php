<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One statutory deduction/contribution within a profile (PAYE, NSSF, SHIF, ...).
 * It declares its calculation strategy, the symbolic base it applies to, the
 * payer, its pipeline order, and strategy params (rate/cap/floor/relief/formula).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('statutory_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('statutory_profile_id')->constrained()->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('strategy');            // flat | percentage | progressive | tiered_cap | formula
            $table->string('base_expression')->default('gross'); // symbolic, e.g. "gross - nssf_ee"
            $table->string('payer')->default('employee');        // employee | employer | both
            $table->unsignedInteger('pipeline_order')->default(0);
            $table->json('params')->nullable();    // rate, amount, cap, floor, relief, formula, ceiling
            $table->foreignId('liability_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->foreignId('expense_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->timestamps();

            $table->unique(['statutory_profile_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('statutory_components');
    }
};

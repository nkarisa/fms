<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A payroll run for an entity and period. Unique per entity/period so a period
 * cannot be run twice (idempotency). Posting produces a single gated journal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->date('period_date');
            $table->string('status')->default('computed'); // computed | posted
            $table->char('currency_code', 3);
            $table->decimal('total_gross', 18, 2)->default(0);
            $table->decimal('total_employee_deductions', 18, 2)->default(0);
            $table->decimal('total_employer_contributions', 18, 2)->default(0);
            $table->decimal('total_net_pay', 18, 2)->default(0);
            $table->foreignId('journal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['entity_id', 'period_date']);
            $table->foreign('currency_code')->references('code')->on('currencies');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_runs');
    }
};

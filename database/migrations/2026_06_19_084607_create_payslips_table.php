<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('statutory_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->char('currency_code', 3);
            $table->decimal('gross', 18, 2)->default(0);
            $table->decimal('total_employee_deductions', 18, 2)->default(0);
            $table->decimal('total_employer_contributions', 18, 2)->default(0);
            $table->decimal('net_pay', 18, 2)->default(0);
            $table->timestamps();

            $table->foreign('currency_code')->references('code')->on('currencies');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslips');
    }
};

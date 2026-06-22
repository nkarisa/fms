<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One line of a payslip. Statutory lines store a full computation trace
 * (component, base, profile version, strategy detail, result) per FR-PAY-3f.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payslip_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payslip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('statutory_component_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type');         // earning | statutory_employee | statutory_employer | net
            $table->string('code')->nullable();
            $table->string('label');
            $table->decimal('base', 18, 2)->nullable();
            $table->decimal('amount', 18, 2);
            $table->json('trace')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslip_lines');
    }
};

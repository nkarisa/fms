<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Country-configurable statutory return formats (FR-PAY-8): per jurisdiction,
 * effective-dated, with the columns, output format, and a mapping from each
 * column to a payroll source (employee field, payslip total, or component code).
 * Admin add/edit/clone — new countries are data, not code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('statutory_return_definitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jurisdiction_id')->constrained()->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('output_format')->default('csv'); // csv | json | xlsx | pdf
            $table->date('effective_date');
            $table->json('columns');   // [{key, label, source}]
            $table->timestamps();

            $table->unique(['jurisdiction_id', 'code', 'effective_date'], 'return_def_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('statutory_return_definitions');
    }
};

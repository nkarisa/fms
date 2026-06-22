<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marginal bands for a ProgressiveBrackets component (e.g. PAYE). Each band
 * applies its rate to the portion of base within [lower, upper).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('statutory_brackets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('statutory_component_id')->constrained()->cascadeOnDelete();
            $table->decimal('lower_bound', 18, 2)->default(0);
            $table->decimal('upper_bound', 18, 2)->nullable(); // null = no upper limit
            $table->decimal('rate', 9, 6);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('statutory_brackets');
    }
};

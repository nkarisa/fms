<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fiscal years are kept per church-location entity (each keeps its own books).
 * Posting is blocked outside an open period (FR-ACC-4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiscal_years', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->string('name');                 // e.g. FY2026
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status')->default('open'); // open|closed
            $table->timestamps();

            $table->unique(['entity_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_years');
    }
};

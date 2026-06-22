<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A payroll statutory jurisdiction (a country, optionally a region within it).
 * The engine is generic; a jurisdiction's rules are data (statutory profiles).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jurisdictions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->constrained()->cascadeOnDelete();
            $table->string('region')->nullable();
            $table->string('name');
            $table->timestamps();

            $table->unique(['country_id', 'region']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jurisdictions');
    }
};

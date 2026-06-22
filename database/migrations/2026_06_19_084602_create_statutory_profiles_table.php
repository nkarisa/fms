<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An effective-dated set of statutory rules for a jurisdiction. A payroll run
 * resolves the profile version effective on its period; published profiles are
 * never mutated, only superseded by a new effective-dated one (FR-PAY-3d).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('statutory_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jurisdiction_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->date('effective_date');
            $table->timestamps();

            $table->unique(['jurisdiction_id', 'effective_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('statutory_profiles');
    }
};

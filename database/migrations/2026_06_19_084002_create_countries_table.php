<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Countries drive both a church location's transacting currency and its
 * payroll statutory jurisdiction (Phase 5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->char('iso2', 2)->unique();       // e.g. UG, KE, US
            $table->string('name');
            $table->char('default_currency_code', 3);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('default_currency_code')->references('code')->on('currencies');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('countries');
    }
};

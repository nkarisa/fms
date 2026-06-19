<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reference table of currencies. USD is the organisation base/reporting
 * currency; each church location transacts in its country's currency.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->char('code', 3)->primary();      // ISO 4217, e.g. USD, UGX, KES
            $table->string('name');
            $table->string('symbol', 8)->nullable();
            $table->unsignedTinyInteger('minor_unit')->default(2); // decimal places
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('currencies');
    }
};

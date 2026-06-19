<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reporting entities form a tree under an organisation: HQ -> (region) ->
 * church location. The root is the HQ. `entity_id` on transactional tables
 * references this table; consolidation rolls up any sub-tree to USD.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('entities')->nullOnDelete();
            $table->string('type')->default('location');   // hq | region | location
            $table->string('name');
            $table->string('code');                         // unique per organisation
            $table->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $table->char('transacting_currency_code', 3)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organisation_id', 'code']);
            $table->foreign('transacting_currency_code')->references('code')->on('currencies');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entities');
    }
};

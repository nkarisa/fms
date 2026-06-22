<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Read-optimised organisation-health snapshot per entity, refreshed by a queued
 * job (NFR-5 / §3.8). The dashboard API serves these rather than computing heavy
 * aggregates on the request. Metrics derive from approved records only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->string('scope')->default('entity'); // entity | consolidated
            $table->char('currency_code', 3);
            $table->date('as_of');
            $table->json('metrics');
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->unique(['entity_id', 'scope']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_snapshots');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A versioned, polymorphic approval workflow bound to a record type (e.g.
 * 'journal'). Editing a workflow creates a new version; in-flight requests stay
 * pinned to the version they started on (FR-APR-16).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_workflows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('record_type');            // e.g. journal, payment, payroll_run
            $table->string('name');
            $table->unsignedInteger('version')->default(1);
            $table->json('conditions')->nullable();   // e.g. {"min_amount":"1000"}
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['organisation_id', 'record_type', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_workflows');
    }
};

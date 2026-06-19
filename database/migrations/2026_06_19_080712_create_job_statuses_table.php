<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tracks the lifecycle of queued long-running work (depreciation, payroll,
 * consolidation/exports, FX import, file migration, dashboard refresh...).
 * The API returns a job_status id the client polls via GET /api/v1/jobs/{id}.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_statuses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type')->index();             // e.g. payroll.run, report.export
            $table->string('status')->default('queued')  // queued|processing|completed|failed
                ->index();
            $table->unsignedTinyInteger('progress')->default(0); // 0..100
            $table->json('payload')->nullable();         // input/context (non-sensitive)
            $table->json('result')->nullable();          // output handle (e.g. file path, ids)
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('job_statuses');
    }
};

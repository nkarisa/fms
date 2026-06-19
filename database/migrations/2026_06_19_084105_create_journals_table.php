<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A balanced double-entry journal. Entity-scoped and recorded in the entity's
 * transacting currency. Once posted it is immutable (FR-ACC-6); corrections are
 * reversing entries. Approval gating (Phase 2) sits in front of posting.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->foreignId('accounting_period_id')->constrained()->cascadeOnDelete();
            $table->string('reference')->nullable();
            $table->string('type')->default('general'); // general|receipt|payment|contra|system
            $table->string('description')->nullable();
            $table->date('journal_date');
            $table->char('currency_code', 3);
            $table->string('status')->default('draft'); // draft|posted|reversed
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reverses_journal_id')->nullable()->constrained('journals')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('currency_code')->references('code')->on('currencies');
            $table->index(['entity_id', 'status', 'journal_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journals');
    }
};

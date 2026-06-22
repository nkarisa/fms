<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A value transfer from one church location to another. The source leg posts on
 * initiation; the destination leg posts only once the receiving location
 * explicitly accepts (FR-IGT-4). Both legs use Due-from/Due-to inter-company
 * control accounts and are eliminated on consolidation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inter_location_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_entity_id')->constrained('entities')->cascadeOnDelete();
            $table->foreignId('destination_entity_id')->constrained('entities')->cascadeOnDelete();
            $table->char('source_currency_code', 3);
            $table->char('destination_currency_code', 3);
            $table->decimal('source_amount', 18, 2);
            $table->decimal('destination_amount', 18, 2);
            $table->string('description')->nullable();
            $table->string('status')->default('pending_acceptance'); // pending_acceptance|accepted|rejected
            $table->foreignId('source_journal_id')->nullable()->constrained('journals')->nullOnDelete();
            $table->foreignId('destination_journal_id')->nullable()->constrained('journals')->nullOnDelete();
            $table->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->foreign('source_currency_code')->references('code')->on('currencies');
            $table->foreign('destination_currency_code')->references('code')->on('currencies');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inter_location_transfers');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Flag inter-company (intra-group) journal lines and record the counterparty
 * entity, so consolidation can eliminate reciprocal balances within scope
 * (FR-IGT-6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_lines', function (Blueprint $table) {
            $table->boolean('is_intercompany')->default(false)->after('cost_center_id');
            $table->foreignId('counterparty_entity_id')->nullable()->after('is_intercompany')
                ->constrained('entities')->nullOnDelete();
            $table->index(['is_intercompany', 'counterparty_entity_id'], 'journal_lines_intercompany_index');
        });
    }

    public function down(): void
    {
        Schema::table('journal_lines', function (Blueprint $table) {
            $table->dropIndex('journal_lines_intercompany_index');
            $table->dropConstrainedForeignId('counterparty_entity_id');
            $table->dropColumn('is_intercompany');
        });
    }
};

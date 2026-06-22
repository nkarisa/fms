<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Escalation support (FR-APR-9): a stage may declare an SLA in hours and a role
 * to escalate to; a request tracks when it entered its current stage and whether
 * it has been escalated.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('approval_stages', function (Blueprint $table) {
            $table->unsignedInteger('escalation_hours')->nullable()->after('allow_self_approval');
            $table->string('escalate_to_role')->nullable()->after('escalation_hours');
        });

        Schema::table('approval_requests', function (Blueprint $table) {
            $table->timestamp('current_stage_entered_at')->nullable()->after('current_stage_id');
            $table->timestamp('escalated_at')->nullable()->after('current_stage_entered_at');
        });
    }

    public function down(): void
    {
        Schema::table('approval_stages', function (Blueprint $table) {
            $table->dropColumn(['escalation_hours', 'escalate_to_role']);
        });
        Schema::table('approval_requests', function (Blueprint $table) {
            $table->dropColumn(['current_stage_entered_at', 'escalated_at']);
        });
    }
};

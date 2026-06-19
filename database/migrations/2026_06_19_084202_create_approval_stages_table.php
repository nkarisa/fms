<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An ordered stage within a workflow. The stage rule decides when it is
 * satisfied: a single actor, all assigned actors, or an N-of-M quorum.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_workflow_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('name');
            $table->string('rule')->default('single');     // single | all | n_of_m
            $table->unsignedInteger('quorum')->nullable();  // required approvals when n_of_m
            $table->boolean('allow_self_approval')->default(false);
            $table->timestamps();

            $table->unique(['approval_workflow_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_stages');
    }
};

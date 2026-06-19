<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who may act on a stage. Actors are attached directly (a named user), via a
 * role (any holder), or via a named scope resolver (e.g. the record entity's
 * "location_head"). The eligible set for a stage is the union of these.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_stage_actors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_stage_id')->constrained()->cascadeOnDelete();
            $table->string('actor_type');   // user | role | scope
            $table->string('actor_value');  // user id | role name | scope key
            $table->timestamps();

            $table->unique(['approval_stage_id', 'actor_type', 'actor_value'], 'stage_actor_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_stage_actors');
    }
};

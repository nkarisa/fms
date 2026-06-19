<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cost centers are per church-location entity. Permanent ones model departments
 * / ministries; project ones model ring-fenced events (e.g. Inerman Conference,
 * Family Day Out) and can be closed once complete.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cost_centers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('cost_centers')->nullOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('type')->default('permanent'); // permanent | project
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('status')->default('active');   // active | closed
            $table->timestamps();

            $table->unique(['entity_id', 'code']);
            $table->index(['entity_id', 'type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cost_centers');
    }
};

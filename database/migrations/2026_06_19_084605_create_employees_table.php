<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An employee of a church-location entity. Tax jurisdiction defaults to the
 * entity's country but can be overridden per employee (FR-PAY-3e).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->constrained('entities')->cascadeOnDelete();
            $table->string('code');
            $table->string('first_name');
            $table->string('last_name');
            $table->foreignId('jurisdiction_id')->nullable()->constrained()->nullOnDelete(); // override
            $table->foreignId('cost_center_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('gross_salary', 18, 2)->default(0);
            $table->date('hire_date')->nullable();
            $table->string('status')->default('active'); // active | inactive
            $table->timestamps();

            $table->unique(['entity_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A stored document attached (polymorphically) to any record — receipts,
 * invoices, payslips, statements. `disk` + `path` locate it on the active
 * backend; `checksum`/`size` support migration verification.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->morphs('documentable');
            $table->foreignId('entity_id')->nullable()->constrained('entities')->nullOnDelete();
            // Which backend the file currently lives on (null = default local disk).
            $table->foreignId('storage_backend_config_id')->nullable()->constrained()->nullOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->string('checksum')->nullable(); // sha256 of contents
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};

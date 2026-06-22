<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-instance document storage backend. Exactly one is active; switching it
 * triggers a migration of existing files. Credentials live in `settings`,
 * encrypted at rest (Golden Rule 6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storage_backend_configs', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('driver');          // local | s3 | gcs | dropbox | google_drive
            $table->text('settings')->nullable(); // encrypted JSON (credentials, bucket, root...)
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storage_backend_configs');
    }
};

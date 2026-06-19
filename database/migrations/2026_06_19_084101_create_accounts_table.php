<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chart of Accounts — defined at the organisation level for comparability
 * across church locations (IPSAS classification: asset, liability, net_assets,
 * revenue, expense). Only postable (leaf) accounts accept journal lines.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('type');                       // asset|liability|net_assets|revenue|expense
            $table->string('subtype')->nullable();        // e.g. current/non-current
            $table->string('normal_balance');             // debit|credit
            $table->boolean('is_postable')->default(true); // leaf accounts only
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['organisation_id', 'code']);
            $table->index(['organisation_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('collections', function (Blueprint $table): void {
            $table->uuid('idempotency_key')->nullable()->after('collector_id');
            $table->unique(['collector_id', 'idempotency_key'], 'uq_collector_collection_idempotency');
        });
    }

    public function down(): void
    {
        Schema::table('collections', function (Blueprint $table): void {
            $table->dropUnique('uq_collector_collection_idempotency');
            $table->dropColumn('idempotency_key');
        });
    }
};

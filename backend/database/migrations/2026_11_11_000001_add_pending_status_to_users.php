<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->enum('status', ['active', 'inactive', 'suspended', 'pending'])
                ->default('active')
                ->change();
        });
    }

    public function down(): void
    {
        if (DB::table('users')->where('status', 'pending')->exists()) {
            throw new RuntimeException('Resolve pending citizen accounts before rolling back their status migration.');
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->enum('status', ['active', 'inactive', 'suspended'])
                ->default('active')
                ->change();
        });
    }
};

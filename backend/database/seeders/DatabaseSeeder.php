<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if ($this->app->environment('production')) {
            throw new RuntimeException('Demo seeding is disabled in production. Create an administrator with php artisan app:create-admin.');
        }

        $this->call(DevelopmentDemoSeeder::class);
    }
}

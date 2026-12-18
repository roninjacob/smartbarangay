<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/** Seeder ng database (para sa local lang). */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /** Nilalagay ang sample data sa database. */
    public function run(): void
    {
        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
    }
}

<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // ADMIN
        User::updateOrCreate(
            ['email' => 'admin@logitrack.test'],
            [
                'first_name' => 'System',
                'last_name' => 'Administrator',
                'password' => Hash::make('Password123!'),
                'role' => 'admin',
                'is_approved' => true,
            ]
        );

        // INSTRUCTOR
        User::updateOrCreate(
            ['email' => 'instructor@test.com'],
            [
                'first_name' => 'Maria',
                'last_name' => 'Santos',
                'password' => Hash::make('Password123!'),
                'role' => 'instructor',
                'is_approved' => true,
            ]
        );

        // STUDENT
        User::updateOrCreate(
            ['email' => 'student@test.com'],
            [
                'first_name' => 'Juan',
                'last_name' => 'Dela Cruz',
                'password' => Hash::make('Password123!'),
                'role' => 'student',
                'program' => 'BSIT',
                'year_section' => '4-1',
                'is_approved' => true,
            ]
        );

    }
}

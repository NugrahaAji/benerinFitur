<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        User::create([
            'name' => 'Administrator',
            'email' => 'admin@arsikom.com',
            'password' => Hash::make('admin123'),
            'role' => 'admin',
            'is_verified' => true,
            'verified_at' => now(),
        ]);

        echo "Admin user berhasil dibuat!\n";
        echo "Email: admin@arsikom.com\n";
        echo "Password: admin123\n";
        echo "PENTING: Segera ganti password setelah login!\n";
    }
}

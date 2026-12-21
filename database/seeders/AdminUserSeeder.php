<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'tmario291@gmail.com'],
            [
                'name' => 'Administrador',
                'password' => '12344321',
                'is_admin' => true,
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );
    }
}

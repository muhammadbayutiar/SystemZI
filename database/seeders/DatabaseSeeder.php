<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('zi.admin_email');
        $password = config('zi.admin_password');

        if (! $email || ! $password) {
            return;
        }

        User::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => 'Administrator Sistem',
                'role' => User::ROLE_ADMIN,
                'password' => $password,
            ],
        );
    }
}

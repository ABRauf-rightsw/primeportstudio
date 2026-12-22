<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('studio.admin_email');
        $password = config('studio.admin_password');
        if (! $email || ! $password || app()->environment('testing')) {
            return;
        }
        $existing = User::whereEmail($email)->first();
        if ($existing?->admin) {
            return;
        }
        if ($existing || ! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 14) {
            throw new \RuntimeException('Use an unregistered admin email and a password of at least 14 characters.');
        }
        $user = new User(['email' => $email, 'password' => $password, 'name' => 'Studio Admin']);
        $user->admin = true;
        $user->save();
    }
}

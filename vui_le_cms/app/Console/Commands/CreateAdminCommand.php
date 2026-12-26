<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreateAdminCommand extends Command
{
    protected $signature = 'admin:create
                            {--email= : Admin email}
                            {--password= : Admin password (min 8 chars)}
                            {--name=Admin VUILE : Display name}';

    protected $description = 'Create or update an admin user (CLI only)';

    public function handle(): int
    {
        $email = $this->option('email') ?: env('ADMIN_EMAIL');
        $password = $this->option('password') ?: env('ADMIN_PASSWORD');
        $name = $this->option('name');

        if (empty($email) || empty($password)) {
            $this->error('Provide --email and --password, or set ADMIN_EMAIL and ADMIN_PASSWORD in .env');
            return self::FAILURE;
        }

        if (strlen($password) < 8) {
            $this->error('Password must be at least 8 characters.');
            return self::FAILURE;
        }

        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => $password,
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        $adminRole = Role::firstOrCreate(['name' => 'admin'], ['guard_name' => 'web']);
        $user->roles()->syncWithoutDetaching([$adminRole->id]);

        if (!$user->streak) {
            $user->streak()->create(['current_streak' => 0, 'longest_streak' => 0]);
        }

        $this->info("Admin ready: {$user->email}");
        return self::SUCCESS;
    }
}

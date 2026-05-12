<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Admin\Models\AdminUser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

final class AdminUserCreateCommand extends Command
{
    protected $signature = 'admin:create
        {email : Admin email}
        {--name= : Display name}
        {--role=compliance : One of super_admin, compliance, support}
        {--password= : Explicit password (omit to be prompted)}';

    protected $description = 'Create an admin console user (compliance reviewer, support, or super-admin).';

    public function handle(): int
    {
        $email = strtolower((string) $this->argument('email'));
        $role = (string) $this->option('role');
        $name = $this->option('name');
        $password = $this->option('password') ?: $this->secret('Password (min 12 chars)');

        if (! in_array($role, ['super_admin', 'compliance', 'support'], true)) {
            $this->error('Invalid role. Use super_admin, compliance, or support.');

            return self::INVALID;
        }
        if (strlen((string) $password) < 12) {
            $this->error('Password must be at least 12 characters.');

            return self::INVALID;
        }
        if (AdminUser::where('email', $email)->exists()) {
            $this->error('Admin with that email already exists.');

            return self::FAILURE;
        }

        AdminUser::create([
            'email' => $email,
            'name' => $name,
            'role' => $role,
            'password' => Hash::make($password),
        ]);

        $this->info("Admin user {$email} created with role {$role}.");

        return self::SUCCESS;
    }
}

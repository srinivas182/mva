<?php

namespace App\Console\Commands;

use App\Enums\PortalRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Creates or updates a portal user with a role, e.g.
 *   php artisan mva:portal-user admin@mayura.org hq_admin
 *   php artisan mva:portal-user expert@mayura.org subject_expert --subjects=Physics --subjects=Chemistry
 */
class PortalUser extends Command
{
    protected $signature = 'mva:portal-user {email} {role : hq_admin or subject_expert} {--name=} {--subjects=*}';

    protected $description = 'Create or update an HQ admin or subject expert';

    public function handle(): int
    {
        $role = PortalRole::tryFrom($this->argument('role'));
        if (! $role) {
            $this->error('Role must be hq_admin or subject_expert.');

            return self::FAILURE;
        }
        $subjects = array_values(array_filter(array_map('trim', $this->option('subjects'))));
        if ($role === PortalRole::SubjectExpert && $subjects === []) {
            $this->error('Give at least one --subjects for a subject expert.');

            return self::FAILURE;
        }
        $email = mb_strtolower($this->argument('email'));
        $user = User::firstWhere('email', $email);
        $password = null;
        if (! $user) {
            $password = Str::password(16);
            $user = User::create([
                'name' => $this->option('name') ?: Str::before($email, '@'), 'email' => $email,
                'password' => Hash::make($password),
            ]);
        }
        $user->forceFill(['role' => $role, 'expert_subjects' => $subjects ?: null, 'email_verified_at' => $user->email_verified_at ?? now()])->save();

        $this->info("{$user->email} is now {$role->label()}".($subjects ? ' for '.implode(', ', $subjects) : '').'.');
        if ($password) {
            $this->warn("Temporary password: {$password} — ask them to change it after signing in.");
        }

        return self::SUCCESS;
    }
}

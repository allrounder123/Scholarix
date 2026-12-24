<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class PromoteUserToAdministratorCommand extends Command
{
    protected $signature = 'scholarships:promote-admin {email : Email of an existing registered user}';

    protected $description = 'Grant administrator access to an existing user from the command line';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error('No registered user exists with that email address.');

            return self::FAILURE;
        }

        if ($user->isAdmin()) {
            $this->info('This user already has administrator access.');

            return self::SUCCESS;
        }

        $user->forceFill(['role' => 'admin'])->save();
        $this->info('Administrator access granted.');

        return self::SUCCESS;
    }
}

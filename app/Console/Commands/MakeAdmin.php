<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class MakeAdmin extends Command
{
    protected $signature = 'user:make-admin {email : Email of a user who has already signed in}';

    protected $description = 'Give a user access to the admin panel';

    public function handle(): int
    {
        $email = strtolower($this->argument('email'));
        $user = User::where('email', $email)->first();
        if (! $user) {
            $this->error("No user with email {$email}. They must sign in once first.");

            return self::FAILURE;
        }

        $user->role = User::ROLE_ADMIN;
        $user->save();
        $this->info("{$user->name} is now an admin.");

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SetUserRole extends Command
{
    protected $signature = 'users:role {email} {role=admin}';

    protected $description = 'Change a user role (admin or client)';

    public function handle(): int
    {
        $validator = Validator::make($this->arguments(), [
            'email' => ['required', 'email'],
            'role' => ['required', Rule::in(['admin', 'client'])],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->components->error('No user found with that email.');

            return self::FAILURE;
        }

        $user->forceFill(['role' => $this->argument('role')])->save();
        $this->components->info($user->name.' is now '.$this->argument('role').'.');

        return self::SUCCESS;
    }
}

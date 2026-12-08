<?php

namespace App\Console\Commands;

use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class CreateUser extends Command
{
    use ProfileValidationRules;

    protected $signature = 'user:create
        {name? : the user\'s name}
        {email? : the user\'s email (used to log in)}
        {--password= : the password, at least 8 characters (asked for when left out)}';

    protected $description = 'Create a user who can log in';

    public function handle(): int
    {
        $input = [
            'name' => $this->argument('name') ?? text('Name', required: true),
            'email' => $this->argument('email') ?? text('Email', required: true),
            'password' => $this->option('password') ?? password('Password', required: true, hint: 'At least 8 characters'),
        ];

        $validator = Validator::make($input, [
            ...$this->profileRules(),
            'password' => ['required', 'string', 'min:8'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::create($validator->validated());

        $this->info("Created user {$user->name} <{$user->email}>.");

        return self::SUCCESS;
    }
}

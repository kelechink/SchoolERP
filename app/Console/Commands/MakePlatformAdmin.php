<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class MakePlatformAdmin extends Command
{
    protected $signature = 'figureedu:make-admin {email} {name}';

    protected $description = 'Create a Figuraid back-office (platform admin) user';

    public function handle(): int
    {
        $email = strtolower($this->argument('email'));

        if (User::withoutGlobalScopes()->whereNull('school_id')->where('email', $email)->exists()) {
            $this->error('A platform admin with that email already exists.');

            return self::FAILURE;
        }

        $password = $this->secret('Password (min 10 characters)');

        $validator = Validator::make(['password' => $password], ['password' => ['required', Password::defaults()]]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first('password'));

            return self::FAILURE;
        }

        $user = new User(['name' => $this->argument('name'), 'email' => $email, 'password' => $password]);
        $user->is_platform_admin = true;
        $user->save();

        $this->info("Platform admin {$email} created. Sign in at admin.".config('figureedu.domain'));

        return self::SUCCESS;
    }
}

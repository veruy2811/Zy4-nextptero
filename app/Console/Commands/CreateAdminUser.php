<?php

namespace App\\Console\\Commands;

use App\\Models\\User;
use Illuminate\\Console\\Command;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Validator;

class CreateAdminUser extends Command
{
    protected $signature = 'zy4:admin:create';

    protected $description = 'Create the first administrator or explicitly promote an existing account.';

    public function handle(): int
    {
        $name = trim((string) $this->ask('Nama admin'));
        $email = strtolower(trim((string) $this->ask('Email admin')));

        $validator = Validator::make(
            ['name' => $name, 'email' => $email],
            ['name' => ['required', 'string', 'max:100'], 'email' => ['required', 'email:rfc', 'max:190']]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $existing = User::query()->where('email', $email)->first();

        if ($existing) {
            if ($existing->is_admin) {
                $this->info('Akun tersebut sudah menjadi administrator.');

                return self::SUCCESS;
            }

            if (! $this->confirm("Akun {$email} sudah ada. Jadikan administrator?", false)) {
                $this->warn('Tidak ada perubahan.');

                return self::SUCCESS;
            }

            $existing->forceFill(['is_admin' => true])->save();
            $this->info("Akun {$email} sekarang menjadi administrator.");

            return self::SUCCESS;
        }

        $password = (string) $this->secret('Password admin (minimal 12 karakter)');
        $confirmation = (string) $this->secret('Ulangi password admin');

        $passwordValidator = Validator::make(
            ['password' => $password, 'password_confirmation' => $confirmation],
            ['password' => ['required', 'string', 'min:12', 'same:password_confirmation']]
        );

        if ($passwordValidator->fails()) {
            foreach ($passwordValidator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($name, $email, $password): void {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
            ]);

            $user->forceFill(['is_admin' => true])->save();
        });

        $this->info("Administrator {$email} berhasil dibuat.");

        return self::SUCCESS;
    }
}

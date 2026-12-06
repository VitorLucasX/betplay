<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class MakeAdmin extends Command
{
    protected $signature = 'users:make-admin {email}';

    protected $description = 'Promove um usuário existente a administrador, com confirmação';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user instanceof User) {
            $this->error('Nenhum usuário com esse e-mail.');

            return self::FAILURE;
        }

        if ($user->is_admin) {
            $this->info(sprintf('%s já é administrador.', $user->username));

            return self::SUCCESS;
        }

        if (! $this->confirm(sprintf('Promover %s (%s) a administrador?', $user->username, $user->email))) {
            $this->info('Nada foi alterado.');

            return self::SUCCESS;
        }

        $user->is_admin = true;
        $user->save();
        $this->info('Permissão concedida.');

        return self::SUCCESS;
    }
}

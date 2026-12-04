<?php

use App\Models\User;
use App\Services\Betting\OpenWallet;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        User::query()->orderBy('id')->each(function (User $user): void {
            app(OpenWallet::class)->for($user);
        });
    }

    public function down(): void
    {
        // As carteiras saem com as tabelas. Esta etapa só abre o saldo de quem já existia.
    }
};

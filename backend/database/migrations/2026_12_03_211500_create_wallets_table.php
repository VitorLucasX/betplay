<?php

use App\Support\SchemaChecks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('balance', 14, 2)->default(0);
            $table->timestamps();
            SchemaChecks::inline($table, 'wallets_balance_non_negative', 'balance >= 0');
        });

        SchemaChecks::add('wallets', 'wallets_balance_non_negative', 'balance >= 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('wallets');
    }
};

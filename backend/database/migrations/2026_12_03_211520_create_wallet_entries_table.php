<?php

use App\Support\SchemaChecks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 40);
            $table->decimal('amount', 14, 2);
            $table->decimal('balance_after', 14, 2);
            $table->string('idempotency_key', 120)->unique();
            $table->timestamps();
            $table->index(['wallet_id', 'id']);
            SchemaChecks::inline($table, 'wallet_entries_amount_positive', 'amount > 0');
            SchemaChecks::inline($table, 'wallet_entries_balance_after_non_negative', 'balance_after >= 0');
        });

        SchemaChecks::add('wallet_entries', 'wallet_entries_amount_positive', 'amount > 0');
        SchemaChecks::add('wallet_entries', 'wallet_entries_balance_after_non_negative', 'balance_after >= 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_entries');
    }
};

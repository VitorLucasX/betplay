<?php

use App\Support\SchemaChecks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('stake', 14, 2);
            $table->decimal('total_odd', 14, 2);
            $table->decimal('potential_return', 14, 2);
            $table->string('status', 20);
            $table->string('idempotency_key', 80)->nullable();
            $table->string('request_hash', 64);
            $table->timestamp('settled_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'idempotency_key']);
            $table->index(['user_id', 'created_at']);
            SchemaChecks::inline($table, 'tickets_stake_positive', 'stake > 0');
            SchemaChecks::inline($table, 'tickets_total_odd_above_one', 'total_odd > 1');
            SchemaChecks::inline($table, 'tickets_potential_return_positive', 'potential_return > 0');
        });

        SchemaChecks::add('tickets', 'tickets_stake_positive', 'stake > 0');
        SchemaChecks::add('tickets', 'tickets_total_odd_above_one', 'total_odd > 1');
        SchemaChecks::add('tickets', 'tickets_potential_return_positive', 'potential_return > 0');
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};

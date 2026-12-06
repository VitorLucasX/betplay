<?php

use App\Support\BrazilianStates;
use App\Support\SchemaChecks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('state', 2)->nullable();
            $table->index('state');
        });

        SchemaChecks::add('users', 'users_state_known', BrazilianStates::checkExpression());
    }

    public function down(): void
    {
        SchemaChecks::drop('users', 'users_state_known');

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['state']);
            $table->dropColumn('state');
        });
    }
};

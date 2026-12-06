<?php

use App\Support\Avatars;
use App\Support\SchemaChecks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('avatar', 16)->nullable();
        });

        SchemaChecks::add('users', 'users_avatar_known', Avatars::checkExpression());
    }

    public function down(): void
    {
        SchemaChecks::drop('users', 'users_avatar_known');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('avatar');
        });
    }
};

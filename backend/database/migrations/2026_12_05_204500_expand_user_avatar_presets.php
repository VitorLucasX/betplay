<?php

use App\Support\Avatars;
use App\Support\SchemaChecks;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        SchemaChecks::drop('users', 'users_avatar_known');
        SchemaChecks::add('users', 'users_avatar_known', Avatars::checkExpression());
    }

    public function down(): void
    {
        SchemaChecks::drop('users', 'users_avatar_known');
        SchemaChecks::add(
            'users',
            'users_avatar_known',
            "avatar is null or avatar in ('a1', 'a2', 'a3', 'a4', 'a5', 'a6', 'photo')",
        );
    }
};

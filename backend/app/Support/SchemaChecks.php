<?php

namespace App\Support;

use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class SchemaChecks
{
    public static function inline(Blueprint $table, string $name, string $expression): void
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            return;
        }

        $table->rawColumn(
            new Expression('constraint '.$name.' check ('.$expression.')'),
            '',
        )->nullable();
    }

    public static function add(string $table, string $name, string $expression): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(sprintf(
            'alter table %s add constraint %s check (%s)',
            $table,
            $name,
            $expression,
        ));
    }

    public static function drop(string $table, string $name): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(sprintf(
            'alter table %s drop constraint if exists %s',
            $table,
            $name,
        ));
    }
}

<?php

use App\Support\SchemaChecks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seasons', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('description', 500)->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamp('frozen_at')->nullable();
            $table->timestamps();
            $table->index('frozen_at');
            SchemaChecks::inline($table, 'seasons_ends_after_start', 'ends_at > starts_at');
        });

        SchemaChecks::add('seasons', 'seasons_ends_after_start', 'ends_at > starts_at');

        Schema::create('season_standings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('season_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('username');
            $table->string('avatar', 16)->nullable();
            $table->string('state', 2)->nullable();
            $table->decimal('points', 14, 2);
            $table->unsignedInteger('hits');
            $table->unsignedInteger('settled');
            $table->unsignedInteger('position');
            $table->timestamps();
            $table->unique(['season_id', 'user_id']);
            $table->index(['season_id', 'position']);
            SchemaChecks::inline($table, 'season_standings_points_non_negative', 'points >= 0');
            SchemaChecks::inline($table, 'season_standings_hits_non_negative', 'hits >= 0');
            SchemaChecks::inline($table, 'season_standings_settled_non_negative', 'settled >= 0');
            SchemaChecks::inline($table, 'season_standings_position_positive', 'position >= 1');
        });

        SchemaChecks::add('season_standings', 'season_standings_points_non_negative', 'points >= 0');
        SchemaChecks::add('season_standings', 'season_standings_hits_non_negative', 'hits >= 0');
        SchemaChecks::add('season_standings', 'season_standings_settled_non_negative', 'settled >= 0');
        SchemaChecks::add('season_standings', 'season_standings_position_positive', 'position >= 1');

        Schema::table('tickets', function (Blueprint $table) {
            $table->index(['status', 'settled_at'], 'tickets_status_settled_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex('tickets_status_settled_at_index');
        });

        Schema::dropIfExists('season_standings');
        Schema::dropIfExists('seasons');
    }
};

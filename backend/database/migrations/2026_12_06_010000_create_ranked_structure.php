<?php

use App\Support\SchemaChecks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seasons', function (Blueprint $table) {
            $table->string('ranked_role', 16)->default('off');
        });

        SchemaChecks::add(
            'seasons',
            'seasons_ranked_role_known',
            "ranked_role in ('off', 'placement', 'ladder')",
        );

        Schema::create('user_ranked_ratings', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('tier');
            $table->foreignId('season_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            SchemaChecks::inline($table, 'user_ranked_ratings_tier_known', 'tier >= 0 and tier <= 23');
        });

        SchemaChecks::add('user_ranked_ratings', 'user_ranked_ratings_tier_known', 'tier >= 0 and tier <= 23');

        Schema::create('ranked_season_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('season_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('username');
            $table->string('avatar', 16)->nullable();
            $table->string('state', 2)->nullable();
            $table->unsignedTinyInteger('tier_before')->nullable();
            $table->unsignedTinyInteger('tier_after');
            $table->string('movement', 16);
            $table->unsignedInteger('division_position');
            $table->unsignedInteger('cohort_size');
            $table->decimal('points', 14, 2);
            $table->unsignedInteger('hits');
            $table->unsignedInteger('settled');
            $table->timestamps();
            $table->unique(['season_id', 'user_id']);
            $table->index(['season_id', 'division_position']);
            SchemaChecks::inline(
                $table,
                'ranked_season_results_tier_before_known',
                'tier_before is null or (tier_before >= 0 and tier_before <= 23)',
            );
            SchemaChecks::inline($table, 'ranked_season_results_tier_after_known', 'tier_after >= 0 and tier_after <= 23');
            SchemaChecks::inline(
                $table,
                'ranked_season_results_movement_known',
                "movement in ('placed', 'promoted', 'stayed', 'relegated')",
            );
            SchemaChecks::inline($table, 'ranked_season_results_points_non_negative', 'points >= 0');
            SchemaChecks::inline($table, 'ranked_season_results_hits_non_negative', 'hits >= 0');
            SchemaChecks::inline($table, 'ranked_season_results_settled_non_negative', 'settled >= 0');
            SchemaChecks::inline($table, 'ranked_season_results_position_positive', 'division_position >= 1');
            SchemaChecks::inline($table, 'ranked_season_results_cohort_positive', 'cohort_size >= 1');
            SchemaChecks::inline(
                $table,
                'ranked_season_results_position_within_cohort',
                'division_position <= cohort_size',
            );
        });

        SchemaChecks::add(
            'ranked_season_results',
            'ranked_season_results_tier_before_known',
            'tier_before is null or (tier_before >= 0 and tier_before <= 23)',
        );
        SchemaChecks::add('ranked_season_results', 'ranked_season_results_tier_after_known', 'tier_after >= 0 and tier_after <= 23');
        SchemaChecks::add(
            'ranked_season_results',
            'ranked_season_results_movement_known',
            "movement in ('placed', 'promoted', 'stayed', 'relegated')",
        );
        SchemaChecks::add('ranked_season_results', 'ranked_season_results_points_non_negative', 'points >= 0');
        SchemaChecks::add('ranked_season_results', 'ranked_season_results_hits_non_negative', 'hits >= 0');
        SchemaChecks::add('ranked_season_results', 'ranked_season_results_settled_non_negative', 'settled >= 0');
        SchemaChecks::add('ranked_season_results', 'ranked_season_results_position_positive', 'division_position >= 1');
        SchemaChecks::add('ranked_season_results', 'ranked_season_results_cohort_positive', 'cohort_size >= 1');
        SchemaChecks::add(
            'ranked_season_results',
            'ranked_season_results_position_within_cohort',
            'division_position <= cohort_size',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('ranked_season_results');
        Schema::dropIfExists('user_ranked_ratings');

        SchemaChecks::drop('seasons', 'seasons_ranked_role_known');

        Schema::table('seasons', function (Blueprint $table) {
            $table->dropColumn('ranked_role');
        });
    }
};

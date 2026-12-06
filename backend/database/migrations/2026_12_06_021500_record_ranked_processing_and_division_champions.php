<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seasons', function (Blueprint $table) {
            $table->timestamp('ranked_processed_at')->nullable();
        });

        Schema::table('ranked_season_results', function (Blueprint $table) {
            $table->boolean('division_champion')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('ranked_season_results', function (Blueprint $table) {
            $table->dropColumn('division_champion');
        });

        Schema::table('seasons', function (Blueprint $table) {
            $table->dropColumn('ranked_processed_at');
        });
    }
};

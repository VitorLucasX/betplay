<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_selections', function (Blueprint $table) {
            $table->unsignedBigInteger('bookmaker_id')->nullable();
            $table->string('bookmaker_name')->nullable();
            $table->string('odds_origin', 20)->nullable();
            $table->timestamp('odds_updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ticket_selections', function (Blueprint $table) {
            $table->dropColumn(['bookmaker_id', 'bookmaker_name', 'odds_origin', 'odds_updated_at']);
        });
    }
};

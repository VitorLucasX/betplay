<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_selections', function (Blueprint $table) {
            $table->index(['status', 'kickoff']);
        });
    }

    public function down(): void
    {
        Schema::table('ticket_selections', function (Blueprint $table) {
            $table->dropIndex(['status', 'kickoff']);
        });
    }
};

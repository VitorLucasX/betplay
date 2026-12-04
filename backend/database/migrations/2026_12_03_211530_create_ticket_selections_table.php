<?php

use App\Support\SchemaChecks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_selections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('fixture_id');
            $table->unsignedBigInteger('competition_id');
            $table->string('competition_name');
            $table->string('home_team');
            $table->string('away_team');
            $table->timestamp('kickoff');
            $table->string('market', 40);
            $table->string('selection', 40);
            $table->decimal('line', 8, 2)->nullable();
            $table->decimal('odd', 8, 2);
            $table->string('status', 20);
            $table->string('result')->nullable();
            $table->timestamps();
            $table->index('fixture_id');
            SchemaChecks::inline($table, 'ticket_selections_odd_above_one', 'odd > 1');
        });

        SchemaChecks::add('ticket_selections', 'ticket_selections_odd_above_one', 'odd > 1');
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_selections');
    }
};

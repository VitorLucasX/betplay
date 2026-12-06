<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('achievement_unlocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('code', 64);
            $table->timestamp('unlocked_at');
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'code']);
        });

        Schema::create('achievement_checks', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('signature', 191);
            $table->json('progress');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('achievement_checks');
        Schema::dropIfExists('achievement_unlocks');
    }
};

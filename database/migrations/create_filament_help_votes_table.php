<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Loaded from the package and also publishable: whichever runs first creates the table.
        if (Schema::hasTable('filament_help_votes')) {
            return;
        }

        Schema::create('filament_help_votes', function (Blueprint $table): void {
            $table->id();
            $table->string('user_id', 64);
            $table->string('article_path');
            $table->boolean('useful');
            $table->string('comment', 1000)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'article_path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('filament_help_votes');
    }
};

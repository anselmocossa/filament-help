<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The migration is loaded from the package and can also be published: whichever runs
        // first creates the table, the other one finds it and does nothing.
        if (Schema::hasTable('filament_help_lesson_progress')) {
            return;
        }

        Schema::create('filament_help_lesson_progress', function (Blueprint $table): void {
            $table->id();
            $table->string('user_id', 64);
            $table->string('lesson_path');
            $table->unsignedTinyInteger('percentage')->default(0);
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'lesson_path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('filament_help_lesson_progress');
    }
};

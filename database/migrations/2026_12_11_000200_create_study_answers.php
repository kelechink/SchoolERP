<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Answers to common opening questions, reused for pupils at the same class level instead of paying for them again.
        Schema::create('study_answers', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('level', 60);
            $table->string('question_key', 191);
            $table->string('question', 600);
            $table->text('answer');
            $table->unsignedInteger('uses')->default(0);
            $table->timestamps();
            $table->unique(['school_id', 'level', 'question_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_answers');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cbt_questions', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained()->cascadeOnDelete();
            $table->string('topic', 100)->nullable();
            $table->text('body');
            $table->json('options');                 // ["...", "...", ...] 2 to 5
            $table->unsignedTinyInteger('answer');   // index into options
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['school_id', 'subject_id', 'school_class_id']);
        });

        Schema::create('cbt_tests', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained()->cascadeOnDelete();
            $table->json('arm_ids');
            $table->string('title', 120);
            $table->text('instructions')->nullable();
            $table->unsignedSmallInteger('duration_minutes');
            $table->dateTime('opens_at');
            $table->dateTime('closes_at');
            $table->json('question_ids');            // the pool; each student gets `question_count` of them
            $table->unsignedSmallInteger('question_count');
            $table->boolean('shuffle')->default(true);
            $table->boolean('show_score')->default(true);
            $table->foreignId('assessment_component_id')->nullable()->constrained()->nullOnDelete(); // CA column to fill
            $table->string('status', 12)->default('draft'); // draft, published, closed
            $table->timestamp('scores_sent_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('cbt_attempts', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cbt_test_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('pin', 8);
            $table->json('question_order')->nullable();
            $table->json('option_orders')->nullable(); // per question: shuffled option indexes
            $table->json('answers')->nullable();       // question id => original option index
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedSmallInteger('correct')->nullable();
            $table->unsignedSmallInteger('total')->nullable();
            $table->decimal('percent', 5, 1)->nullable();
            $table->string('ip', 45)->nullable();
            $table->unsignedSmallInteger('extra_minutes')->default(0);
            $table->timestamps();
            $table->unique(['cbt_test_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cbt_attempts');
        Schema::dropIfExists('cbt_tests');
        Schema::dropIfExists('cbt_questions');
    }
};

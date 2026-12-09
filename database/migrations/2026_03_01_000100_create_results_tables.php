<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_arm_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assessment_component_id')->constrained()->cascadeOnDelete();
            $table->decimal('value', 5, 2)->nullable();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['student_id', 'subject_id', 'term_id', 'assessment_component_id'], 'scores_unique_cell');
            $table->index(['school_id', 'term_id', 'class_arm_id']);
        });

        Schema::create('score_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('score_id')->constrained()->cascadeOnDelete();
            $table->decimal('old_value', 5, 2)->nullable();
            $table->decimal('new_value', 5, 2)->nullable();
            $table->string('reason')->nullable();
            $table->boolean('after_publication')->default(false);
            $table->string('client_id', 64)->nullable(); // offline change id
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        // Applied offline changes, so a replayed sync is applied once.
        Schema::create('sync_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('client_id', 64);
            $table->string('kind', 30);
            $table->string('outcome', 20); // applied, rejected
            $table->string('message')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'client_id']);
        });

        Schema::create('subject_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_arm_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->decimal('total', 5, 2);
            $table->string('grade', 10)->nullable();
            $table->string('remark', 40)->nullable();
            $table->unsignedSmallInteger('position')->nullable();
            $table->decimal('class_average', 5, 2)->nullable();
            $table->decimal('class_highest', 5, 2)->nullable();
            $table->decimal('class_lowest', 5, 2)->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'subject_id', 'term_id']);
            $table->index(['school_id', 'term_id', 'class_arm_id']);
        });

        Schema::create('result_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_arm_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->decimal('total', 7, 2)->default(0);
            $table->decimal('average', 5, 2)->default(0);
            $table->unsignedSmallInteger('subjects_count')->default(0);
            $table->unsignedSmallInteger('position')->nullable();
            $table->unsignedSmallInteger('out_of')->default(0);
            $table->string('verify_code', 16)->nullable()->unique();
            $table->timestamps();
            $table->unique(['student_id', 'term_id']);
            $table->index(['school_id', 'term_id', 'class_arm_id']);
        });

        Schema::create('trait_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('domain', 20); // affective, psychomotor
            $table->string('trait', 60);
            $table->unsignedTinyInteger('rating'); // 1-5
            $table->timestamps();
            $table->unique(['student_id', 'term_id', 'trait']);
        });

        Schema::create('result_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->text('class_teacher_comment')->nullable();
            $table->foreignId('class_teacher_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('principal_comment')->nullable();
            $table->foreignId('principal_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('days_present')->nullable();
            $table->unsignedSmallInteger('days_absent')->nullable();
            $table->unsignedSmallInteger('days_late')->nullable();
            $table->timestamps();
            $table->unique(['student_id', 'term_id']);
        });

        Schema::create('result_publications', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_arm_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('draft'); // draft, approved, published
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('computed_at')->nullable();
            $table->timestamps();
            $table->unique(['term_id', 'class_arm_id']);
        });

        Schema::create('report_batches', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_arm_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('queued'); // queued, running, done, failed
            $table->string('path')->nullable();
            $table->unsignedSmallInteger('count')->default(0);
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['report_batches', 'result_publications', 'result_comments', 'trait_ratings', 'result_summaries', 'subject_results', 'sync_receipts', 'score_audits', 'scores'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

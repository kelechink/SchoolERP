<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->json('settings')->nullable();
        });

        Schema::create('academic_sessions', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 20); // 2026/2027
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_current')->default(false);
            $table->timestamps();
            $table->unique(['school_id', 'name']);
        });

        Schema::create('terms', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_session_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('number'); // 1, 2, 3
            $table->string('name', 40);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->date('next_term_starts_on')->nullable();
            $table->boolean('is_current')->default(false);
            $table->timestamps();
            $table->unique(['academic_session_id', 'number']);
        });

        Schema::create('grading_scales', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('type', 20)->default('score'); // score, descriptive
            $table->timestamps();
        });

        Schema::create('grade_bands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grading_scale_id')->constrained()->cascadeOnDelete();
            $table->string('grade', 10);
            $table->decimal('min_score', 5, 2);
            $table->decimal('max_score', 5, 2);
            $table->string('remark', 40)->nullable();
            $table->decimal('point', 4, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('sections', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('code', 20); // creche, nursery, primary, jss, sss
            $table->string('curriculum', 30)->default('nigerian');
            $table->foreignId('grading_scale_id')->nullable()->constrained()->nullOnDelete();
            $table->string('report_template', 40)->default('standard');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['school_id', 'code']);
        });

        Schema::create('assessment_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->string('name', 30); // CA1, CA2, Exam
            $table->unsignedSmallInteger('max_score');
            $table->boolean('is_exam')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('school_classes', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40); // JSS 1
            $table->string('national_code', 20)->nullable(); // mapping for CA export
            $table->unsignedSmallInteger('level'); // promotion order across the school
            $table->boolean('is_final')->default(false); // graduating class
            $table->timestamps();
            $table->unique(['school_id', 'name']);
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('code', 20)->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'name']);
        });

        Schema::create('class_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_optional')->default(false);
            $table->timestamps();
            $table->unique(['school_class_id', 'subject_id']);
        });
    }

    public function down(): void
    {
        foreach (['class_subjects', 'subjects', 'school_classes', 'assessment_components', 'sections', 'grade_bands', 'grading_scales', 'terms', 'academic_sessions'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('schools', fn (Blueprint $table) => $table->dropColumn('settings'));
    }
};

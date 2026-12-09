<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('staff_no', 30);
            $table->string('title', 20)->nullable();
            $table->string('first_name', 60);
            $table->string('last_name', 60);
            $table->string('other_names', 60)->nullable();
            $table->string('gender', 10)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('job_title', 80)->nullable();
            $table->string('department', 60)->nullable();
            $table->string('employment_type', 20)->default('full_time');
            $table->date('started_on')->nullable();
            $table->text('qualifications')->nullable();
            $table->string('trcn_number', 40)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('status', 20)->default('active'); // active, exited
            $table->date('exited_on')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['school_id', 'staff_no']);
        });

        Schema::create('class_arms', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained()->cascadeOnDelete();
            $table->string('name', 20); // A, B, Gold
            $table->foreignId('class_teacher_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->timestamps();
            $table->unique(['school_class_id', 'name']);
        });

        Schema::create('teacher_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_arm_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            // One subject teacher per subject per arm.
            $table->unique(['class_arm_id', 'subject_id']);
        });

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('admission_no', 30);
            $table->string('first_name', 60);
            $table->string('middle_name', 60)->nullable();
            $table->string('last_name', 60);
            $table->string('gender', 10);
            $table->date('date_of_birth')->nullable();
            $table->text('nin')->nullable();          // encrypted
            $table->text('nlin')->nullable();         // encrypted
            $table->text('medical_notes')->nullable(); // encrypted
            $table->string('address')->nullable();
            $table->string('previous_school')->nullable();
            $table->string('photo_path')->nullable();
            $table->string('status', 20)->default('active'); // active, withdrawn, transferred, graduated
            $table->date('admitted_on')->nullable();
            $table->date('left_on')->nullable();
            $table->string('left_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['school_id', 'admission_no']);
            $table->index(['school_id', 'status']);
        });

        Schema::create('guardians', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 20)->nullable();
            $table->string('name', 120);
            $table->string('phone', 20); // E.164, used to match siblings
            $table->string('alt_phone', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('occupation', 80)->nullable();
            $table->string('address')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['school_id', 'phone']);
        });

        Schema::create('guardian_student', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guardian_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('relationship', 30)->default('parent');
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->unique(['guardian_id', 'student_id']);
        });

        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_arm_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('active'); // active, promoted, repeated, left
            $table->timestamps();
            $table->unique(['student_id', 'academic_session_id']);
            $table->index(['school_id', 'academic_session_id', 'class_arm_id']);
        });
    }

    public function down(): void
    {
        foreach (['enrollments', 'guardian_student', 'guardians', 'students', 'teacher_assignments', 'class_arms', 'staff'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

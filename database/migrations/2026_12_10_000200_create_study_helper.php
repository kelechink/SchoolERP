<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A parent's say-so for their child to use the AI study helper.
        Schema::table('students', function (Blueprint $table) {
            $table->timestamp('study_consent_at')->nullable();
            $table->foreignId('study_consent_guardian_id')->nullable()->constrained('guardians')->nullOnDelete();
        });

        Schema::create('study_chats', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120)->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'student_id', 'last_message_at']);
        });

        Schema::create('study_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('study_chat_id')->constrained()->cascadeOnDelete();
            $table->string('role', 12); // student, helper, notice
            $table->text('body');
            $table->string('screen', 20)->nullable(); // what the safety screen found
            $table->string('model', 40)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->timestamp('created_at')->nullable();
        });

        // Things a person must look at: possible harm to a child, or misuse.
        Schema::create('safeguarding_flags', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('study_message_id')->nullable()->constrained()->nullOnDelete();
            $table->string('severity', 10); // urgent, concern
            $table->string('category', 30);
            $table->string('status', 12)->default('open'); // open, reviewed
            $table->text('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'status', 'severity']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('safeguarding_flags');
        Schema::dropIfExists('study_messages');
        Schema::dropIfExists('study_chats');
        Schema::table('students', function (Blueprint $table) {
            $table->dropConstrainedForeignId('study_consent_guardian_id');
            $table->dropColumn('study_consent_at');
        });
    }
};

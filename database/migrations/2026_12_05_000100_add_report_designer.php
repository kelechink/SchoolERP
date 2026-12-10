<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Curriculum profiles and the report card designer: each section keeps
     * its own report layout (JSON), and early-years sections can record
     * descriptive observations instead of scores.
     */
    public function up(): void
    {
        Schema::table('sections', function (Blueprint $table) {
            $table->json('report_design')->nullable()->after('report_template');
        });

        Schema::create('observations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_arm_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->string('descriptor', 30)->nullable(); // e.g. Emerging, Expected, Exceeding
            $table->text('note')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['term_id', 'student_id', 'subject_id']);
            $table->index(['school_id', 'term_id', 'class_arm_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('observations');
        Schema::table('sections', fn (Blueprint $table) => $table->dropColumn('report_design'));
    }
};

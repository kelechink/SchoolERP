<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A termly scheme of work: what a class will be taught in a subject, week by week.
        Schema::create('schemes_of_work', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete(); // author
            $table->string('status', 12)->default('draft'); // draft, submitted, approved, returned
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->unique(['term_id', 'school_class_id', 'subject_id']);
        });

        Schema::create('scheme_of_work_weeks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scheme_of_work_id')->constrained('schemes_of_work')->cascadeOnDelete();
            $table->unsignedTinyInteger('week');
            $table->string('topic', 200);
            $table->text('objectives')->nullable();
            $table->string('resources', 500)->nullable();
            $table->timestamps();
            $table->unique(['scheme_of_work_id', 'week']);
        });

        // Weekly lesson notes point at the week of the scheme they deliver.
        Schema::table('lesson_notes', function (Blueprint $table) {
            $table->unsignedTinyInteger('week_no')->nullable()->after('week_starting');
        });
    }

    public function down(): void
    {
        Schema::table('lesson_notes', fn (Blueprint $table) => $table->dropColumn('week_no'));
        Schema::dropIfExists('scheme_of_work_weeks');
        Schema::dropIfExists('schemes_of_work');
    }
};

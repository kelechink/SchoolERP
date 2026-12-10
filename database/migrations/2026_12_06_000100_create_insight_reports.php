<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * AI insights: a weekly snapshot of students at risk and weak subjects
     * with a written summary, and AI-drafted report comments that a teacher
     * approves before they count.
     */
    public function up(): void
    {
        Schema::create('insight_reports', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->date('week_starting');
            $table->json('data');
            $table->text('summary')->nullable();
            $table->string('written_by', 20)->default('rules'); // the model name, or rules
            $table->timestamps();
            $table->unique(['school_id', 'week_starting']);
        });

        Schema::table('result_comments', function (Blueprint $table) {
            $table->text('class_teacher_draft')->nullable()->after('class_teacher_user_id');
            $table->text('principal_draft')->nullable()->after('principal_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('result_comments', fn (Blueprint $table) => $table->dropColumn(['class_teacher_draft', 'principal_draft']));
        Schema::dropIfExists('insight_reports');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Weekly practice quizzes drafted by the AI from each week's lesson notes. */
    public function up(): void
    {
        Schema::table('cbt_questions', function (Blueprint $table) {
            $table->text('explanation')->nullable()->after('answer'); // shown to students after practice
            $table->string('difficulty', 8)->nullable()->after('explanation'); // easy, medium, hard
            $table->string('source', 10)->default('teacher')->after('difficulty'); // teacher, ai
            $table->foreignId('lesson_note_id')->nullable()->after('source')->constrained()->nullOnDelete();
        });

        Schema::table('cbt_tests', function (Blueprint $table) {
            $table->string('kind', 10)->default('test')->after('title'); // test, practice
            $table->foreignId('lesson_note_id')->nullable()->after('kind')->constrained()->nullOnDelete();
            $table->date('week_starting')->nullable()->after('lesson_note_id');
            $table->text('sources')->nullable()->after('instructions'); // what the AI checked, one per line
            $table->timestamp('reported_at')->nullable()->after('scores_sent_at'); // weekly summary sent to parents
        });

        Schema::table('students', function (Blueprint $table) {
            $table->string('practice_pin', 8)->nullable()->after('admission_no'); // one PIN for every weekly practice
        });
    }

    public function down(): void
    {
        Schema::table('students', fn (Blueprint $table) => $table->dropColumn('practice_pin'));
        Schema::table('cbt_tests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lesson_note_id');
            $table->dropColumn(['kind', 'week_starting', 'sources', 'reported_at']);
        });
        Schema::table('cbt_questions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lesson_note_id');
            $table->dropColumn(['explanation', 'difficulty', 'source']);
        });
    }
};

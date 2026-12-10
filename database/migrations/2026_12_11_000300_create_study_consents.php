<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every consent decision, kept as evidence: who, for which child, which version of the form, when and from where.
        Schema::create('study_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guardian_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 12); // given, withdrawn
            $table->string('form_version', 20);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 200)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['student_id', 'id']);
        });
        Schema::table('students', fn (Blueprint $table) => $table->string('study_consent_version', 20)->nullable()->after('study_consent_guardian_id'));
    }

    public function down(): void
    {
        Schema::table('students', fn (Blueprint $table) => $table->dropColumn('study_consent_version'));
        Schema::dropIfExists('study_consents');
    }
};

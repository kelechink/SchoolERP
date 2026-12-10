<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Multi-campus schools. Each campus stays a school of its own (classes,
     * staff, fees, store and logins), joined in a group. The group owner has
     * one linked login per campus, tied by group_person, and switches with
     * a one-time hand-off. Transfers keep both campus records and link them.
     */
    public function up(): void
    {
        Schema::create('school_groups', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name');
            $table->timestamps();
        });

        Schema::table('schools', function (Blueprint $table) {
            $table->foreignId('school_group_id')->nullable()->after('account_manager_id')->constrained()->nullOnDelete();
            $table->string('campus_name', 60)->nullable()->after('school_group_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->ulid('group_person')->nullable()->index(); // same person across a group's campuses
        });

        Schema::create('campus_transfers', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('from_student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('to_school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('to_student_id')->constrained('students')->cascadeOnDelete();
            $table->unsignedBigInteger('balance_kobo')->default(0); // left owing at the old campus
            $table->string('reason')->nullable();
            $table->foreignId('transferred_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('platform_invoices', function (Blueprint $table) {
            $table->unsignedInteger('group_student_count')->nullable()->after('student_count');
        });
    }

    public function down(): void
    {
        Schema::table('platform_invoices', fn (Blueprint $table) => $table->dropColumn('group_student_count'));
        Schema::dropIfExists('campus_transfers');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('group_person'));
        Schema::table('schools', function (Blueprint $table) {
            $table->dropConstrainedForeignId('school_group_id');
            $table->dropColumn('campus_name');
        });
        Schema::dropIfExists('school_groups');
    }
};

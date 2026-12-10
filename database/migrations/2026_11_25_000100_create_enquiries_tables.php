<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Prospective parents: walk-ins, calls and web enquiries, followed up until they enrol. */
    public function up(): void
    {
        Schema::create('enquiries', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('parent_name', 120);
            $table->string('phone', 20);
            $table->string('email', 160)->nullable();
            $table->string('child_name', 120)->nullable();
            $table->unsignedTinyInteger('children')->default(1);
            $table->foreignId('school_class_id')->nullable()->constrained()->nullOnDelete(); // class of interest
            $table->string('source', 12)->default('walk_in');   // walk_in, phone, website, referral, social, event, other
            $table->string('stage', 12)->default('new');        // new, contacted, visited, applied, enrolled, lost
            $table->text('notes')->nullable();
            $table->string('lost_reason', 160)->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('application_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('follow_ups_sent')->default(0);
            $table->timestamp('next_follow_up_at')->nullable();
            $table->timestamp('last_contacted_at')->nullable();
            $table->boolean('auto_follow_up')->default(true);
            $table->timestamp('converted_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['school_id', 'stage']);
            $table->index(['school_id', 'phone']);
        });

        Schema::create('enquiry_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enquiry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 12); // note, call, message, stage, visit
            $table->text('body');
            $table->timestamps();
        });

        // Every school gets enquiries: it is part of the essentials plan.
        foreach (DB::table('schools')->pluck('id') as $schoolId) {
            DB::table('school_modules')->updateOrInsert(['school_id' => $schoolId, 'module' => 'enquiries'], ['enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('enquiry_activities');
        Schema::dropIfExists('enquiries');
        DB::table('school_modules')->where('module', 'enquiries')->delete();
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Milestone 6: term close and promotion, support, guided tours and platform billing. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('terms', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
        });

        // One row per student per session move: what was decided and by whom.
        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->foreignId('to_session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_arm_id')->constrained('class_arms')->cascadeOnDelete();
            $table->foreignId('to_arm_id')->nullable()->constrained('class_arms')->nullOnDelete();
            $table->string('decision', 12); // promote, repeat, graduate, leave
            $table->decimal('average', 5, 2)->nullable();
            $table->boolean('overridden')->default(false);
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['from_session_id', 'student_id']);
        });

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('raised_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject', 200);
            $table->string('category', 30);
            $table->string('priority', 10)->default('normal'); // urgent, normal, low
            $table->string('status', 15)->default('open'); // open, waiting, resolved
            $table->timestamp('first_response_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'priority']);
        });

        Schema::create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('support_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('from_figuraid')->default(false);
            $table->text('body');
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->timestamps();
        });

        Schema::create('site_visits', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->date('visited_on');
            $table->string('visitor', 120);
            $table->text('work_done');
            $table->text('follow_ups')->nullable();
            $table->foreignId('signed_off_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('signed_off_at')->nullable();
            $table->timestamps();
        });

        // Platform-wide, edited from the back office.
        Schema::create('product_tours', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('title', 120);
            $table->json('roles');
            $table->string('route', 120)->nullable(); // starts on this page
            $table->json('steps'); // [{element, title, text: {en, pcm}}]
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });

        Schema::create('user_tour_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('tour_key', 60);
            $table->unsignedInteger('version');
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('skipped_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'tour_key']);
        });

        // Figuraid's invoices to schools: not tenant data.
        Schema::create('platform_invoices', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30)->unique();
            $table->string('period', 60); // e.g. 2026/2027 First Term
            $table->unsignedInteger('student_count');
            $table->unsignedBigInteger('price_per_student_kobo');
            $table->unsignedBigInteger('discount_kobo')->default(0);
            $table->unsignedBigInteger('amount_kobo');
            $table->date('due_on');
            $table->string('status', 12)->default('unpaid'); // unpaid, paid, void
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_reference')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'period']);
        });
    }

    public function down(): void
    {
        foreach (['platform_invoices', 'user_tour_progress', 'product_tours', 'site_visits', 'support_messages', 'support_tickets', 'promotions'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('terms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('closed_by');
            $table->dropColumn('closed_at');
        });
    }
};

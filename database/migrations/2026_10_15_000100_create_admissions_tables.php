<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            // pending_fee, new, test_scheduled, offered, admitted, rejected, withdrawn
            $table->string('status', 16)->default('new');
            $table->string('first_name', 60);
            $table->string('last_name', 60);
            $table->string('other_names', 60)->nullable();
            $table->string('gender', 10);
            $table->date('date_of_birth');
            $table->foreignId('school_class_id')->constrained()->cascadeOnDelete(); // class applied for
            $table->string('previous_school', 150)->nullable();
            $table->string('parent_name', 120);
            $table->string('parent_phone', 20);
            $table->string('parent_email', 150)->nullable();
            $table->string('relationship', 20)->default('parent');
            $table->string('address', 255)->nullable();
            $table->text('medical_notes')->nullable();
            $table->text('applicant_notes')->nullable();
            $table->json('documents')->nullable(); // [{path, name}]
            $table->timestamp('consent_at');
            $table->unsignedBigInteger('fee_kobo')->default(0);
            $table->string('fee_reference', 40)->nullable()->unique();
            $table->string('fee_method', 20)->nullable(); // paystack, cash, transfer, waived
            $table->timestamp('fee_paid_at')->nullable();
            $table->dateTime('test_at')->nullable();
            $table->string('test_venue', 150)->nullable();
            $table->decimal('test_score', 5, 1)->nullable();
            $table->text('assessment_notes')->nullable();
            $table->foreignId('offer_class_arm_id')->nullable()->constrained('class_arms')->nullOnDelete();
            $table->date('offer_expires_on')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('accepted_at')->nullable(); // parent accepted the offer online
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['school_id', 'number']);
            $table->index(['school_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};

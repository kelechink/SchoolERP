<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Salary structure and bank details, one row per staff member.
        Schema::create('staff_pay', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->unique()->constrained('staff')->cascadeOnDelete();
            $table->unsignedBigInteger('basic_kobo')->default(0);
            $table->json('allowances')->nullable(); // [{name, kobo}]
            $table->boolean('pension')->default(true);
            $table->boolean('paye')->default(true);
            $table->text('bank_name')->nullable();       // encrypted
            $table->text('account_number')->nullable();  // encrypted
            $table->text('account_name')->nullable();    // encrypted
            $table->timestamps();
        });

        Schema::create('staff_loans', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->string('kind', 12)->default('loan'); // loan, advance
            $table->unsignedBigInteger('amount_kobo');
            $table->unsignedBigInteger('monthly_kobo');
            $table->unsignedBigInteger('balance_kobo');
            $table->string('note', 200)->nullable();
            $table->string('status', 12)->default('active'); // active, cleared
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->date('month'); // first day of the month
            $table->string('status', 12)->default('draft'); // draft, approved, paid
            $table->unsignedBigInteger('gross_kobo')->default(0);
            $table->unsignedBigInteger('deductions_kobo')->default(0);
            $table->unsignedBigInteger('net_kobo')->default(0);
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'month']);
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->unsignedBigInteger('basic_kobo');
            $table->json('allowances')->nullable();   // [{name, kobo}]
            $table->unsignedBigInteger('gross_kobo');
            $table->json('deductions')->nullable();   // [{name, kobo, kind}]
            $table->unsignedBigInteger('deductions_kobo');
            $table->bigInteger('net_kobo');
            $table->unsignedTinyInteger('days_late')->default(0);
            $table->unsignedTinyInteger('days_absent')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['payroll_run_id', 'staff_id']);
        });

        Schema::create('appraisals', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('appraiser_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('indicators')->nullable(); // computed when the form is opened, frozen when shared
            $table->json('ratings')->nullable();    // criterion => 1..5
            $table->decimal('overall', 3, 1)->nullable();
            $table->text('strengths')->nullable();
            $table->text('improvements')->nullable();
            $table->string('status', 14)->default('draft'); // draft, shared, acknowledged
            $table->text('staff_comment')->nullable();
            $table->timestamp('shared_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();
            $table->unique(['staff_id', 'term_id']);
        });

        Schema::create('staff_queries', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->string('kind', 14); // query, commendation
            $table->string('subject', 150);
            $table->text('details');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('response')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['staff_queries', 'appraisals', 'payslips', 'payroll_runs', 'staff_loans', 'staff_pay'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

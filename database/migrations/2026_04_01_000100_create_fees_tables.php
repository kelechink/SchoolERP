<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Milestone 4: fees, invoices, payments, Paystack. All money is in kobo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_items', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('category', 30)->default('tuition');
            $table->boolean('is_optional')->default(false);
            $table->unsignedSmallInteger('priority')->default(100); // lower is paid first within an invoice
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['school_id', 'name']);
        });

        Schema::create('fee_structures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fee_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount_kobo');
            $table->timestamps();
            $table->unique(['term_id', 'school_class_id', 'fee_item_id'], 'fee_structures_unique');
        });

        Schema::create('discounts', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('type', 10); // percent, fixed
            $table->unsignedBigInteger('value'); // percent (0-100) or kobo
            $table->foreignId('fee_item_id')->nullable()->constrained()->nullOnDelete(); // null = whole invoice (non-optional items)
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('discount_student', function (Blueprint $table) {
            $table->id();
            $table->foreignId('discount_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['discount_id', 'student_id']);
        });

        // Optional items a student takes this term (bus, lunch ...).
        Schema::create('optional_fee_student', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fee_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['fee_item_id', 'student_id']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->string('status', 20)->default('open'); // open, paid, carried, void
            $table->foreignId('carried_to_invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['student_id', 'term_id']);
            $table->unique(['school_id', 'number']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fee_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->unsignedBigInteger('amount_kobo');
            $table->unsignedBigInteger('discount_kobo')->default(0);
            $table->unsignedBigInteger('paid_kobo')->default(0);
            $table->unsignedSmallInteger('sort')->default(100);
            $table->boolean('is_carry_forward')->default(false);
            $table->timestamps();
        });

        Schema::create('instalments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->date('due_on');
            $table->unsignedBigInteger('amount_kobo');
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete(); // the invoice paid from, if any
            $table->unsignedBigInteger('amount_kobo');
            $table->unsignedBigInteger('unallocated_kobo')->default(0); // credit left after allocation
            $table->string('method', 20); // paystack, dedicated_account, cash, transfer, pos, bank_deposit
            $table->string('status', 20); // initiated, pending_approval, successful, rejected, failed
            $table->string('reference', 100)->unique(); // our reference / Paystack reference, global
            $table->string('receipt_no', 30)->nullable();
            $table->string('payer_name')->nullable();
            $table->string('payer_email')->nullable();
            $table->text('note')->nullable();
            $table->string('evidence_path')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->json('gateway_data')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'status']);
            $table->unique(['school_id', 'receipt_no']);
        });

        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_line_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount_kobo');
            $table->timestamps();
        });

        Schema::create('dedicated_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('customer_code', 50)->unique();
            $table->string('bank_name')->nullable();
            $table->string('account_number', 20)->nullable();
            $table->string('account_name')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamps();
        });

        // Not tenant-scoped: every Paystack event we receive, for idempotency and audit.
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);
            $table->string('event_key', 150)->unique(); // provider + event + reference
            $table->string('event', 50);
            $table->foreignId('school_id')->nullable()->constrained()->nullOnDelete();
            $table->string('outcome', 30)->nullable();
            $table->json('payload');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['webhook_events', 'dedicated_accounts', 'payment_allocations', 'payments', 'instalments', 'invoice_lines',
            'invoices', 'optional_fee_student', 'discount_student', 'discounts', 'fee_structures', 'fee_items'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

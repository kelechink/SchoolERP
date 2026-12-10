<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['school_id', 'name']);
        });

        // Money going out that payroll and the store don't already record: diesel, repairs, exam fees, rent.
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $table->foreignId('term_id')->nullable()->constrained()->nullOnDelete();
            $table->date('spent_on');
            $table->unsignedBigInteger('amount_kobo');
            $table->string('payee', 120);
            $table->string('method', 20); // cash, transfer, pos, cheque
            $table->string('reference', 80)->nullable();
            $table->string('description', 500)->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('status', 12)->default('pending'); // pending, approved, rejected
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('review_note', 300)->nullable();
            $table->timestamps();
            $table->index(['school_id', 'status', 'spent_on']);
        });

        // Every school gets expenses and accounts: it is part of the essentials plan.
        foreach (DB::table('schools')->pluck('id') as $schoolId) {
            DB::table('school_modules')->updateOrInsert(['school_id' => $schoolId, 'module' => 'accounts'], ['enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
        DB::table('school_modules')->where('module', 'accounts')->delete();
    }
};

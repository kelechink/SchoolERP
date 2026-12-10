<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Milestone 7: the AI school assistant, its knowledge base, conversations and handovers. */
return new class extends Migration
{
    public function up(): void
    {
        // One row per school: how its assistant behaves.
        Schema::create('ai_assistants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->string('name', 60);
            $table->string('tone', 20)->default('warm'); // warm, formal, brief
            $table->json('jobs')->nullable();            // which jobs are on
            $table->json('approval_kinds')->nullable();  // message kinds staff must approve before sending
            $table->unsignedInteger('monthly_message_cap')->default(2000);
            $table->string('whatsapp_phone_number_id', 40)->nullable()->unique();
            $table->unsignedSmallInteger('rate_limit_per_hour')->default(20);
            $table->timestamps();
        });

        Schema::create('knowledge_documents', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('path');
            $table->string('original_name');
            $table->string('status', 12)->default('draft'); // draft, published
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('reviewed_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->unsignedInteger('chunk_count')->default(0);
            $table->timestamps();
        });

        Schema::create('knowledge_items', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('category', 30); // calendar, fees, bank, uniform, books, hours, transport, contacts, policy, faq, other
            $table->string('title', 160);
            $table->text('body');
            $table->string('status', 12)->default('draft'); // draft, published
            $table->string('source', 12)->default('manual'); // manual, system, gap
            $table->string('system_key', 40)->nullable(); // for auto-filled items
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('reviewed_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'system_key']);
        });

        // Searchable passages from items and documents (MySQL full-text; LIKE elsewhere).
        Schema::create('knowledge_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('knowledge_item_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('knowledge_document_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('body');
            $table->timestamps();
        });
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE knowledge_chunks ADD FULLTEXT knowledge_chunks_fulltext (title, body)');
        }

        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guardian_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone', 32)->nullable();
            $table->string('channel', 12); // whatsapp, portal (last used)
            $table->string('status', 15)->default('assistant'); // assistant, staff (handed over)
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('staff_read_at')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'phone']);
        });

        Schema::create('ai_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ai_conversation_id')->constrained()->cascadeOnDelete();
            $table->string('role', 12); // parent, assistant, staff
            $table->string('channel', 12);
            $table->text('body');
            $table->string('status', 20)->default('delivered'); // delivered, queued, pending_approval, skipped
            $table->foreignId('message_id')->nullable()->constrained()->nullOnDelete(); // outbound send log
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();    // staff author or approver
            $table->json('meta')->nullable(); // sources quoted, model, usage
            $table->timestamps();
        });

        Schema::create('ai_tool_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ai_conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ai_message_id')->nullable()->constrained()->nullOnDelete();
            $table->string('tool', 40);
            $table->json('input')->nullable();
            $table->json('output')->nullable();
            $table->boolean('is_error')->default(false);
            $table->timestamps();
        });

        Schema::create('handover_tickets', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ai_conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guardian_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category', 20); // complaint, fees, academic, other
            $table->string('reason', 20);   // asked_by_assistant, rule, parent_request, refusal
            $table->text('summary');
            $table->string('assigned_role', 30);
            $table->string('status', 10)->default('open'); // open, resolved
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'status']);
        });

        Schema::create('payment_promises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guardian_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ai_conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->date('promised_on');
            $table->unsignedBigInteger('amount_kobo')->nullable();
            $table->bigInteger('balance_kobo'); // balance when the promise was made
            $table->string('status', 10)->default('pending'); // pending, reminded, kept, broken
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('unanswered_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ai_conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->text('question');
            $table->string('status', 10)->default('open'); // open, answered, dismissed
            $table->foreignId('knowledge_item_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        // The morning digest of overnight parent messages, one per school per day.
        Schema::create('assistant_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->date('for_date');
            $table->text('body');
            $table->json('stats')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'for_date']);
        });

        // Out-of-hours AI first reply in the Figuraid support room.
        Schema::table('support_messages', function (Blueprint $table) {
            $table->boolean('is_ai')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('support_messages', fn (Blueprint $table) => $table->dropColumn('is_ai'));
        foreach (['assistant_summaries', 'unanswered_questions', 'payment_promises', 'handover_tickets', 'ai_tool_calls',
            'ai_messages', 'ai_conversations', 'knowledge_chunks', 'knowledge_items', 'knowledge_documents', 'ai_assistants'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

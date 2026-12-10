<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * In-app messaging between the school and parents: a school-wide
     * channel, one channel per class arm, and a private thread per family.
     * Free to send; WhatsApp or SMS only nudges a parent who hasn't read it.
     */
    public function up(): void
    {
        Schema::create('chat_threads', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 8); // general, class, direct
            $table->foreignId('class_arm_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('guardian_id')->nullable()->constrained()->cascadeOnDelete();
            $table->boolean('parents_can_post')->default(false); // channels: announcements only unless switched on
            $table->timestamp('last_post_at')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'kind']);
        });

        Schema::create('chat_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chat_thread_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('author', 8); // staff, parent
            $table->text('body');
            $table->timestamp('hidden_at')->nullable(); // removed by a moderator
            $table->foreignId('hidden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('nudged_at')->nullable(); // WhatsApp/SMS reminder sent for this unread post
            $table->timestamps();
            $table->index(['chat_thread_id', 'id']);
        });

        Schema::create('chat_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chat_thread_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('last_read_post_id')->default(0);
            $table->timestamps();
            $table->unique(['chat_thread_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['chat_reads', 'chat_posts', 'chat_threads'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

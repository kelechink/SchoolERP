<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();         // encrypted
            $table->text('two_factor_recovery_codes')->nullable(); // encrypted JSON of hashes
            $table->timestamp('two_factor_confirmed_at')->nullable();
        });

        // Browsers a person has signed in from. A new one triggers an email.
        Schema::create('user_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('fingerprint', 64);
            $table->string('label', 120);
            $table->string('ip_address', 45)->nullable();
            $table->string('trust_token_hash', 64)->nullable(); // "skip the code on this device"
            $table->timestamp('trusted_until')->nullable();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->unique(['user_id', 'fingerprint']);
        });

        // Platform staff opening a school to help, with the reason recorded.
        Schema::create('support_sessions', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admin_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('as_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason', 500);
            $table->string('ticket_ref', 60)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_sessions');
        Schema::dropIfExists('user_devices');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']));
    }
};

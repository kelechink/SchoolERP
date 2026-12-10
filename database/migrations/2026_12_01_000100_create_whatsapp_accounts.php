<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A school's own WhatsApp Business number. Without one (or while it is
        // not connected) the school sends from the shared FigureEdu number.
        Schema::create('whatsapp_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('draft'); // draft, connected, failed, paused
            $table->string('phone_number_id', 40)->unique();
            $table->string('business_account_id', 40)->nullable();
            $table->text('access_token');                    // encrypted
            $table->text('app_secret')->nullable();          // encrypted; signs webhooks from the school's own Meta app
            $table->string('template', 80)->nullable();
            $table->string('template_language', 10)->default('en');
            $table->string('webhook_key', 40)->unique();
            $table->string('verify_token', 40);
            $table->string('display_phone', 30)->nullable();
            $table->string('verified_name')->nullable();
            $table->string('quality_rating', 20)->nullable();
            $table->string('last_error')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('webhook_seen_at')->nullable();
            $table->timestamps();
        });

        // Which number a message actually went out on: own (the school's) or shared.
        Schema::table('messages', function (Blueprint $table) {
            $table->string('sender', 10)->nullable()->after('channel');
        });
    }

    public function down(): void
    {
        Schema::table('messages', fn (Blueprint $t) => $t->dropColumn('sender'));
        Schema::dropIfExists('whatsapp_accounts');
    }
};

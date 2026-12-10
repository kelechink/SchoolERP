<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Figuraid back office: an editable plans and add-ons catalogue, signed
     * contracts per school with renewal dates, and an account manager per
     * school.
     */
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->json('value');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('school_contracts', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // service_agreement, dpa, other
            $table->string('title', 120);
            $table->date('signed_on')->nullable();
            $table->date('renews_on')->nullable();
            $table->string('path')->nullable();
            $table->string('original_name')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['school_id', 'kind']);
        });

        Schema::table('schools', function (Blueprint $table) {
            $table->foreignId('account_manager_id')->nullable()->after('is_founding')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('schools', fn (Blueprint $table) => $table->dropConstrainedForeignId('account_manager_id'));
        Schema::dropIfExists('school_contracts');
        Schema::dropIfExists('platform_settings');
    }
};

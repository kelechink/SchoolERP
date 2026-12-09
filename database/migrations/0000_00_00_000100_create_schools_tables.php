<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schools', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name');
            $table->string('slug', 63)->unique();
            $table->string('plan', 32)->default('essentials');
            $table->string('status', 32)->default('active'); // active, read_only, suspended
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('address')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('primary_colour', 7)->default('#1e3a8a');
            $table->string('secondary_colour', 7)->default('#f59e0b');
            $table->string('setup_fee_status', 32)->default('unpaid'); // unpaid, paid, waived
            $table->boolean('is_founding')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('school_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('domain')->unique();
            $table->boolean('is_primary')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('school_modules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('module', 64);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
            $table->unique(['school_id', 'module']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_modules');
        Schema::dropIfExists('school_domains');
        Schema::dropIfExists('schools');
    }
};

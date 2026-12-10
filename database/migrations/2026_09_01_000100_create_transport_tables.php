<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 9: bus tracking. The school runs its own buses; the crew's
 * phone sends the location during a trip and the escort marks children on
 * and off. Trips, locations and boarding records are kept for 30 days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bus_routes', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('notes', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('bus_stops', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bus_route_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->decimal('latitude', 9, 6);
            $table->decimal('longitude', 9, 6);
            $table->time('morning_time')->nullable(); // planned pick-up
            $table->time('afternoon_time')->nullable(); // planned drop-off
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('buses', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60); // "Bus 1"
            $table->string('plate_number', 20)->nullable();
            $table->unsignedSmallInteger('capacity')->default(30);
            $table->foreignId('bus_route_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignId('escort_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('bus_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bus_route_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bus_stop_id')->constrained()->cascadeOnDelete();
            $table->boolean('morning')->default(true);
            $table->boolean('afternoon')->default(true);
            $table->timestamps();
            $table->unique('student_id');
        });

        Schema::create('bus_trips', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bus_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bus_route_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10); // morning (to school), afternoon (home)
            $table->string('status', 10)->default('running'); // running, ended
            $table->foreignId('started_by')->constrained('users');
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->decimal('last_latitude', 9, 6)->nullable();
            $table->decimal('last_longitude', 9, 6)->nullable();
            $table->timestamp('last_located_at')->nullable();
            $table->timestamp('stale_alerted_at')->nullable();
            $table->json('approached_stops')->nullable(); // stop ids parents were told about
            $table->timestamps();
            $table->index(['school_id', 'status']);
        });

        Schema::create('bus_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bus_trip_id')->constrained()->cascadeOnDelete();
            $table->decimal('latitude', 9, 6);
            $table->decimal('longitude', 9, 6);
            $table->unsignedSmallInteger('accuracy')->nullable(); // metres
            $table->timestamp('recorded_at');
            $table->index(['bus_trip_id', 'recorded_at']);
        });

        Schema::create('bus_trip_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bus_trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('event', 10); // boarded, dropped
            $table->foreignId('bus_stop_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method', 10)->default('list'); // scan, list
            $table->foreignId('user_id')->constrained();
            $table->timestamp('happened_at');
            $table->timestamps();
            $table->unique(['bus_trip_id', 'student_id', 'event']);
        });

        Schema::table('platform_invoices', function (Blueprint $table) {
            $table->unsignedBigInteger('addons_kobo')->default(0)->after('discount_kobo');
            $table->json('addons')->nullable()->after('addons_kobo'); // [{name, quantity, unit_kobo}]
        });
    }

    public function down(): void
    {
        Schema::table('platform_invoices', fn (Blueprint $table) => $table->dropColumn(['addons_kobo', 'addons']));
        foreach (['bus_trip_events', 'bus_locations', 'bus_trips', 'bus_assignments', 'buses', 'bus_stops', 'bus_routes'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

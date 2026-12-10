<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 8: inventory and the school store. Stock on hand lives on each
 * variant and only changes through stock_movements (one row per change,
 * always with the user who made it). Quantities are unsigned, so the
 * database refuses negative stock even if the code ever tried.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->boolean('is_consumable')->default(false); // issued to staff, not sold
            $table->unsignedSmallInteger('sort')->default(100);
            $table->timestamps();
            $table->unique(['school_id', 'name']);
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('inventory_items', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inventory_category_id')->constrained()->restrictOnDelete();
            $table->string('name', 150);
            $table->string('description', 500)->nullable();
            $table->string('photo_path')->nullable();
            $table->boolean('sold_in_store')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('item_variants', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inventory_item_id')->constrained()->cascadeOnDelete();
            $table->string('label', 80)->default('Standard'); // size, class or colour
            $table->foreignId('school_class_id')->nullable()->constrained()->nullOnDelete(); // a class-specific variant
            $table->string('sku', 50)->nullable();
            $table->unsignedBigInteger('unit_cost_kobo')->default(0);
            $table->unsignedBigInteger('price_kobo')->default(0);
            $table->unsignedInteger('on_hand')->default(0);
            $table->unsignedInteger('reserved')->default(0); // held for orders not yet collected
            $table->unsignedInteger('reorder_level')->default(0);
            $table->string('location', 80)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['school_id', 'sku']);
        });

        Schema::create('stock_deliveries', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('invoice_no', 60)->nullable();
            $table->string('invoice_path')->nullable();
            $table->date('received_on');
            $table->unsignedBigInteger('total_cost_kobo')->default(0);
            $table->unsignedBigInteger('paid_kobo')->default(0); // paid to the supplier so far
            $table->string('notes', 500)->nullable();
            $table->foreignId('received_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10)->default('open'); // open, closed
            $table->string('notes', 500)->nullable();
            $table->foreignId('started_by')->constrained('users');
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_count_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_count_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_variant_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('expected');
            $table->unsignedInteger('counted')->nullable();
            $table->timestamps();
            $table->unique(['stock_count_id', 'item_variant_id']);
        });

        Schema::create('class_book_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->foreignId('school_class_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inventory_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->boolean('is_required')->default(true);
            $table->timestamps();
            $table->unique(['term_id', 'school_class_id', 'inventory_item_id'], 'class_book_lists_unique');
        });

        Schema::create('store_orders', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('number', 30);
            $table->foreignId('guardian_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('term_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('placed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('channel', 10)->default('portal'); // portal, counter
            // pending (online payment started), reserved (pay at pickup or add to fees),
            // paid, partly_collected, collected, cancelled, refunded
            $table->string('status', 20)->default('pending');
            $table->string('payment_method', 20); // paystack, cash, pos, transfer, invoice
            $table->unsignedBigInteger('total_kobo');
            $table->string('reference', 60)->nullable()->unique();
            $table->string('pickup_code', 12);
            $table->timestamp('reserved_until')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('payment_recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('invoice_line_id')->nullable()->constrained()->nullOnDelete();
            $table->json('gateway_data')->nullable();
            $table->timestamp('collected_at')->nullable();
            $table->string('cancelled_reason', 255)->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'number']);
            $table->unique(['school_id', 'pickup_code']);
            $table->index(['school_id', 'status']);
        });

        Schema::create('store_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_variant_id')->constrained()->restrictOnDelete();
            $table->string('description', 200);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('collected_quantity')->default(0);
            $table->unsignedBigInteger('unit_price_kobo');
            $table->unsignedBigInteger('unit_cost_kobo')->default(0);
            $table->timestamps();
        });

        Schema::create('pickups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->json('items'); // [{item: store_order_item_id, quantity}]
            $table->string('client_id', 64)->nullable(); // offline scans
            $table->timestamp('collected_at');
            $table->timestamps();
        });

        Schema::create('inventory_requests', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // price, refund, issue, invoice
            $table->string('status', 10)->default('pending'); // pending, approved, declined
            $table->foreignId('item_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('store_order_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->json('payload');
            $table->string('reason', 500)->nullable();
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->timestamps();
            $table->index(['school_id', 'status']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_variant_id')->constrained()->cascadeOnDelete();
            // opening, delivery, sale, issue, damage, write_off, count, return
            $table->string('type', 20);
            $table->integer('quantity'); // + in, - out
            $table->unsignedInteger('on_hand_after');
            $table->unsignedBigInteger('unit_cost_kobo')->default(0);
            $table->unsignedBigInteger('unit_price_kobo')->default(0); // sales only
            $table->foreignId('stock_delivery_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('store_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('stock_count_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('inventory_request_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->string('reason', 255)->nullable();
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
            $table->index(['school_id', 'type', 'created_at']);
        });

        Schema::create('store_cash_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->date('for_date');
            $table->foreignId('storekeeper_id')->constrained('users');
            $table->unsignedBigInteger('expected_kobo');
            $table->unsignedBigInteger('counted_kobo');
            $table->string('notes', 255)->nullable();
            $table->foreignId('reconciled_by')->constrained('users');
            $table->timestamps();
            $table->unique(['school_id', 'for_date', 'storekeeper_id'], 'store_cash_unique');
        });
    }

    public function down(): void
    {
        foreach (['store_cash_reconciliations', 'stock_movements', 'inventory_requests', 'pickups', 'store_order_items', 'store_orders',
            'class_book_lists', 'stock_count_lines', 'stock_counts', 'stock_deliveries', 'item_variants', 'inventory_items', 'suppliers', 'inventory_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

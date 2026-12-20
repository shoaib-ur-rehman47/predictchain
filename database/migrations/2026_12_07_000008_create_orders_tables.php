<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_number')->unique(); // e.g. FB-20261207-0001
            $table->string('channel'); // OrderChannel enum value
            $table->string('fulfillment'); // FulfillmentType enum value
            $table->string('status'); // OrderStatus enum value
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('table_id')->nullable()->constrained('tables')->nullOnDelete();
            $table->foreignId('salesperson_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('rider_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_name')->nullable();
            $table->string('customer_phone')->nullable()->index();
            $table->text('delivery_address')->nullable();
            $table->string('token_number')->nullable(); // counter queue token
            $table->unsignedInteger('subtotal_minor')->default(0);
            $table->unsignedInteger('tax_minor')->default(0);
            $table->unsignedInteger('service_charge_minor')->default(0);
            $table->unsignedInteger('discount_minor')->default(0);
            $table->unsignedInteger('delivery_fee_minor')->default(0);
            $table->unsignedInteger('total_minor')->default(0);
            $table->string('promo_code')->nullable();
            $table->string('idempotency_key')->unique()->nullable();
            $table->dateTime('scheduled_for')->nullable();
            $table->text('special_note')->nullable();
            $table->dateTime('accepted_at')->nullable();
            $table->dateTime('ready_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['branch_id', 'status']);
            $table->index(['channel', 'status']);
            $table->index(['salesperson_id', 'created_at']);
            $table->index(['customer_phone', 'created_at']);
            $table->index('created_at');
        });
        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->foreignId('combo_id')->nullable()->constrained('combos')->nullOnDelete();
            $table->foreignId('item_variant_id')->nullable()->constrained('item_variants')->nullOnDelete();
            $table->string('name'); // snapshot at order time
            $table->unsignedInteger('unit_price_minor');
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedInteger('line_total_minor');
            $table->json('removed_ingredients')->nullable();
            $table->text('special_note')->nullable();
            $table->timestamps();
            $table->index('order_id');
        });
        Schema::create('order_item_addons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_item_id')->constrained('order_items')->cascadeOnDelete();
            $table->foreignId('addon_id')->nullable()->constrained('addons')->nullOnDelete();
            $table->string('name');
            $table->unsignedInteger('price_minor')->default(0);
            $table->unsignedTinyInteger('quantity')->default(1);
            $table->timestamps();
            $table->index('order_item_id');
        });
        Schema::create('order_status_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index(['order_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_history');
        Schema::dropIfExists('order_item_addons');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};

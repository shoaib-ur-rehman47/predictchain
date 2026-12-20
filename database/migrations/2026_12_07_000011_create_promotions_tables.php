<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Promotions only. The `settings` and `activity_logs` tables are created by
 * 2026_12_07_000007_create_activity_logs_settings_site_contents_tables.php
 * (sibling slice); creating them again here would fail the migration run.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique()->nullable();
            $table->string('name');
            $table->enum('type', ['percent', 'fixed', 'free_delivery']);
            $table->unsignedInteger('value_minor')->default(0); // percent value stored here too (e.g. 10 = 10%)
            $table->unsignedInteger('max_discount_minor')->nullable();
            $table->unsignedInteger('minimum_order_minor')->default(0);
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('usage_count')->default(0);
            $table->unsignedInteger('per_customer_limit')->nullable();
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['code', 'is_active']);
        });
        Schema::create('promo_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('promotion_id')->constrained('promotions')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->unsignedInteger('discount_minor');
            $table->timestamps();
            $table->index(['promotion_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promo_redemptions');
        Schema::dropIfExists('promotions');
    }
};

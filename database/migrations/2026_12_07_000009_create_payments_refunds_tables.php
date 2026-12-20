<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('method'); // PaymentMethod enum value
            $table->string('gateway')->nullable(); // cod|stripe|jazzcash|easypaisa
            $table->string('reference')->nullable()->index();
            $table->string('status')->default('pending'); // PaymentStatus enum value
            $table->unsignedInteger('amount_minor');
            $table->string('currency', 3)->default('PKR');
            $table->json('gateway_response')->nullable();
            $table->timestamps();
            $table->index(['order_id', 'status']);
        });
        Schema::create('refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('amount_minor');
            $table->string('reason')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payments');
    }
};

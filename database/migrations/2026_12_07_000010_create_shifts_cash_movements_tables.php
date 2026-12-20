<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->dateTime('opened_at');
            $table->dateTime('closed_at')->nullable();
            $table->unsignedInteger('opening_cash_minor')->default(0);
            $table->unsignedInteger('expected_cash_minor')->nullable();
            $table->unsignedInteger('counted_cash_minor')->nullable();
            $table->integer('cash_difference_minor')->nullable();
            $table->text('close_note')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'opened_at']);
            $table->index(['branch_id', 'opened_at']);
        });
        Schema::create('cash_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shift_id')->constrained('shifts')->cascadeOnDelete();
            $table->enum('type', ['sale', 'refund', 'in', 'out']);
            $table->integer('amount_minor'); // signed: in positive, out negative
            $table->string('reason')->nullable();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->timestamps();
            $table->index(['shift_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('shifts');
    }
};

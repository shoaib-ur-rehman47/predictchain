<?php

declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['is_active', 'sort_order']);
        });
        Schema::create('items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete(); // null = all branches
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->unsignedInteger('base_price_minor'); // PKR paisa
            $table->unsignedInteger('cost_price_minor')->nullable(); // hidden from sales role
            $table->boolean('is_available')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_spicy')->default(false);
            $table->boolean('is_vegetarian')->default(false);
            $table->unsignedInteger('prep_time_minutes')->default(15);
            $table->unsignedInteger('sort_order')->default(0);
            $table->json('allergens')->nullable();
            $table->json('nutrition')->nullable(); // {calories, protein_g, ...}
            $table->string('dominant_color', 7)->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['category_id', 'is_available', 'sort_order']);
            $table->index('is_featured');
        });
        Schema::create('item_variants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->string('name'); // e.g. Regular / Large
            $table->unsignedInteger('price_minor');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_available')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index('item_id');
        });
        Schema::create('addon_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('name'); // e.g. Extra Toppings
            $table->unsignedTinyInteger('min_select')->default(0);
            $table->unsignedTinyInteger('max_select')->default(5);
            $table->boolean('is_required')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('addons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('addon_group_id')->constrained('addon_groups')->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('price_minor')->default(0);
            $table->boolean('is_available')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index('addon_group_id');
        });
        Schema::create('item_addon_group', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('addon_group_id')->constrained('addon_groups')->cascadeOnDelete();
            $table->unique(['item_id', 'addon_group_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('item_addon_group');
        Schema::dropIfExists('addons');
        Schema::dropIfExists('addon_groups');
        Schema::dropIfExists('item_variants');
        Schema::dropIfExists('items');
        Schema::dropIfExists('categories');
    }
};

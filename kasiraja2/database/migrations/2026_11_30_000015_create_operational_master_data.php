<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dining_tables', function (Blueprint $table): void {
            $this->master($table);
            $table->unsignedSmallInteger('capacity');
        });

        Schema::create('customers', function (Blueprint $table): void {
            $this->master($table);
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
        });

        Schema::create('inventory_items', function (Blueprint $table): void {
            $this->master($table);
            $table->string('kind', 20);
            $table->string('unit', 32);
            $table->index(['merchant_id', 'kind']);
        });

        Schema::create('recipe_components', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('inventory_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 4);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['merchant_id', 'product_id', 'inventory_item_id'], 'recipe_component_unique');
        });
    }

    private function master(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('merchant_id')->constrained()->restrictOnDelete();
        $table->string('name', 150);
        $table->timestamp('archived_at')->nullable();
        $table->timestamps();
        $table->index(['merchant_id', 'name']);
    }

    public function down(): void
    {
        foreach (['recipe_components', 'inventory_items', 'customers', 'dining_tables'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

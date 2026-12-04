<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('addon_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('name_key', 120);
            $table->unsignedSmallInteger('min_selections')->default(0);
            $table->unsignedSmallInteger('max_selections')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'name_key']);
        });

        Schema::create('addon_options', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('group_id');
            $table->string('name', 120);
            $table->string('name_key', 120);
            $table->decimal('price_delta', 12, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['group_id', 'name_key']);
            $table->foreign(['tenant_id', 'group_id'])->references(['tenant_id', 'id'])->on('addon_groups')->cascadeOnDelete();
        });

        Schema::create('product_addon_groups', function (Blueprint $table): void {
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('group_id');
            $table->primary(['product_id', 'group_id']);
            $table->foreign(['tenant_id', 'product_id'])->references(['tenant_id', 'id'])->on('products')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'group_id'])->references(['tenant_id', 'id'])->on('addon_groups')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_addon_groups');
        Schema::dropIfExists('addon_options');
        Schema::dropIfExists('addon_groups');
    }
};

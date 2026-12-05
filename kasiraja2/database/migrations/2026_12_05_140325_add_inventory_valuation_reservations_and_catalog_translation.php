<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $t) {
            $t->decimal('cost_price', 24, 12)->nullable()->change();
            $t->decimal('stock_value', 32, 8)->nullable();
            $t->string('valuation_source')->nullable();
            $t->unsignedInteger('asset_maintenance')->default(0);
        });
        Schema::table('inventory_movements', function (Blueprint $t) {
            $t->decimal('value_delta', 32, 8)->nullable();
            $t->decimal('balance_value', 32, 8)->nullable();
            $t->json('conversion_snapshot')->nullable();
        });
        Schema::create('ingredient_conversions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('inventory_item_id')->constrained()->cascadeOnDelete();
            $t->string('code', 40);
            $t->decimal('base_quantity', 24, 8);
            $t->unique(['inventory_item_id', 'code']);
            $t->timestamps();
        });
        foreach (['recipe_components', 'addon_components'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->decimal('input_quantity', 24, 8)->nullable();
                $t->string('input_unit', 40)->nullable();
                $t->decimal('conversion_factor', 24, 8)->nullable();
            });
        }
        Schema::table('product_categories', fn (Blueprint $t) => $t->string('menu_kind', 20)->default('other'));
        Schema::create('reservation_settings', function (Blueprint $t) {
            $t->foreignId('merchant_id')->primary()->constrained();
            $t->boolean('enabled')->default(false);
            $t->unsignedInteger('duration_minutes')->default(90);
            $t->unsignedInteger('grace_minutes')->default(15);
            $t->json('schedule');
            $t->timestamps();
        });
        Schema::create('table_reservations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('merchant_id')->constrained();
            $t->foreignId('customer_id')->nullable()->constrained();
            $t->foreignId('table_id')->nullable()->constrained('dining_tables');
            $t->string('customer_name', 150);
            $t->string('phone', 40)->nullable();
            $t->unsignedInteger('party_size');
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');
            $t->string('status', 24)->default('pending');
            $t->text('notes')->nullable();
            $t->unsignedInteger('version')->default(0);
            $t->timestamps();
            $t->index(['merchant_id', 'starts_at', 'status']);
        });
        Schema::create('reservation_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reservation_id')->constrained('table_reservations');
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('status', 24);
            $t->string('reason', 500)->nullable();
            $t->timestamp('created_at');
        });
        Schema::create('catalog_translations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained();
            $t->string('source_hash', 64);
            $t->text('source_text');
            $t->string('target_locale', 5)->default('en');
            $t->string('status', 20)->default('queued');
            $t->text('translated_text')->nullable();
            $t->unsignedInteger('attempts')->default(0);
            $t->string('error_code', 80)->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'source_hash', 'target_locale'], 'catalog_translation_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_translations');
        Schema::dropIfExists('reservation_events');
        Schema::dropIfExists('table_reservations');
        Schema::dropIfExists('reservation_settings');
        Schema::dropIfExists('ingredient_conversions');
        Schema::table('product_categories', fn (Blueprint $t) => $t->dropColumn('menu_kind'));
        foreach (['recipe_components', 'addon_components'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['input_quantity', 'input_unit', 'conversion_factor']));
        }
        Schema::table('inventory_movements', fn (Blueprint $t) => $t->dropColumn(['value_delta', 'balance_value', 'conversion_snapshot']));
        Schema::table('inventory_items', fn (Blueprint $t) => $t->dropColumn(['stock_value', 'valuation_source', 'asset_maintenance']));
    }
};

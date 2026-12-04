<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('customers', 'pin_hash')) {
            Schema::table('customers', function (Blueprint $t) {
                $t->string('pin_hash')->nullable();
                $t->unsignedInteger('pin_version')->default(0);
            });
        }
        if (! Schema::hasTable('customer_pin_tokens')) {
            Schema::create('customer_pin_tokens', function (Blueprint $t) {
                $t->id();
                $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
                $t->foreignId('user_id')->constrained();
                $t->string('hash', 64)->unique();
                $t->timestamp('expires_at');
                $t->timestamp('used_at')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasColumn('public_menu_links', 'default_slot')) {
            Schema::table('public_menu_links', function (Blueprint $t) {
                $t->unsignedTinyInteger('default_slot')->nullable();
                $t->unique(['merchant_id', 'default_slot']);
            });
        }
        if (! Schema::hasColumn('sales_orders', 'origin')) {
            Schema::table('sales_orders', function (Blueprint $t) {
                $t->unsignedBigInteger('opened_shift_id')->nullable()->change();
                $t->string('origin', 16)->default('pos');
                $t->string('fulfillment', 16)->default('dine_in');
                $t->string('public_hash', 64)->nullable()->unique();
                $t->text('public_ciphertext')->nullable();
                $t->boolean('stock_pending')->default(false);
                $t->boolean('hold_locked')->default(false);
                $t->timestamp('reservation_deadline')->nullable();
                $t->string('split_mode', 16)->default('full');

            });
        }
        if (! Schema::hasIndex('sales_orders', 'orders_reservation_lookup')) {
            Schema::table('sales_orders', fn (Blueprint $t) => $t->index(['merchant_id', 'stock_pending', 'reservation_deadline'], 'orders_reservation_lookup'));
        }
        if (! Schema::hasIndex('sales_orders', 'sales_orders_public_hash_unique')) {
            Schema::table('sales_orders', fn (Blueprint $t) => $t->unique('public_hash'));
        }
        if (! Schema::hasTable('stock_reservations')) {
            Schema::create('stock_reservations', function (Blueprint $t) {
                $t->id();
                $t->foreignId('order_id')->constrained('sales_orders')->cascadeOnDelete();
                $t->foreignId('inventory_item_id')->constrained()->restrictOnDelete();
                $t->unsignedBigInteger('units');
                $t->unique(['order_id', 'inventory_item_id']);
                $t->index('inventory_item_id');
            });
        }
        if (! Schema::hasTable('order_payment_parts')) {
            Schema::create('order_payment_parts', function (Blueprint $t) {
                $t->id();
                $t->foreignId('order_id')->constrained('sales_orders')->cascadeOnDelete();
                $t->unsignedSmallInteger('position');
                $t->unsignedBigInteger('amount_minor');
                $t->json('items')->nullable();
                $t->string('label', 80);
                $t->string('status', 20)->default('pending');
                $t->string('token_hash', 64)->unique();
                $t->text('token_ciphertext');
                $t->string('method', 20)->nullable();
                $t->string('qr_path')->nullable();
                $t->string('proof_path')->nullable();
                $t->string('proof_hash', 64)->nullable();
                $t->string('reason', 500)->nullable();
                $t->foreignId('shift_id')->nullable()->constrained('cashier_shifts')->restrictOnDelete();
                $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $t->unsignedBigInteger('received_minor')->nullable();
                $t->timestamp('paid_at')->nullable();
                $t->timestamp('refunded_at')->nullable();
                $t->timestamps();
                $t->unique(['order_id', 'position']);
            });
        }
        if (! Schema::hasTable('order_payment_actions')) {
            Schema::create('order_payment_actions', function (Blueprint $t) {
                $t->id();
                $t->foreignId('order_id')->constrained('sales_orders')->cascadeOnDelete();
                $t->string('request_id', 32);
                $t->string('hash', 64);
                $t->json('response');
                $t->timestamp('created_at');
                $t->unique(['order_id', 'request_id']);
            });
        }
        if (! Schema::hasTable('order_status_events')) {
            Schema::create('order_status_events', function (Blueprint $t) {
                $t->id();
                $t->foreignId('order_id')->constrained('sales_orders')->cascadeOnDelete();
                $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $t->string('status', 32);
                $t->string('note', 500)->nullable();
                $t->timestamp('created_at');
            });
        }
        if (! Schema::hasColumn('cashflow_entries', 'event_key')) {
            Schema::table('cashflow_entries', function (Blueprint $t) {
                $t->string('event_key', 100)->nullable()->unique();
                $t->foreignId('payment_part_id')->nullable()->constrained('order_payment_parts')->restrictOnDelete();
            });
        }
        DB::table('cashflow_entries')->whereNotNull('order_id')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $r) {
                DB::table('cashflow_entries')->where('id', $r->id)->update(['event_key' => 'order:'.$r->order_id.':'.$r->source]);
            }
        });
        if (! Schema::hasIndex('cashflow_entries', 'cashflow_order_lookup')) {
            Schema::table('cashflow_entries', fn (Blueprint $t) => $t->index('order_id', 'cashflow_order_lookup'));
        }
        if (Schema::hasIndex('cashflow_entries', 'cashflow_entries_order_id_source_unique')) {
            Schema::table('cashflow_entries', fn (Blueprint $t) => $t->dropUnique(['order_id', 'source']));
        }
    }

    public function down(): void
    {
        if (DB::table('order_payment_parts')->exists()) {
            throw new RuntimeException('Pembayaran split tidak dapat dihapus melalui rollback; gunakan migrasi maju.');
        }
        Schema::table('cashflow_entries', function (Blueprint $t) {
            $t->dropConstrainedForeignId('payment_part_id');
            $t->dropColumn('event_key');
            $t->unique(['order_id', 'source']);
        });
        Schema::dropIfExists('order_status_events');
        Schema::dropIfExists('order_payment_actions');
        Schema::dropIfExists('order_payment_parts');
        Schema::dropIfExists('stock_reservations');
        Schema::dropIfExists('customer_pin_tokens');
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['pin_hash', 'pin_version']));
        Schema::table('public_menu_links', function (Blueprint $t) {
            $t->dropUnique(['merchant_id', 'default_slot']);
            $t->dropColumn('default_slot');
        });
        Schema::table('sales_orders', fn (Blueprint $t) => $t->dropColumn(['origin', 'fulfillment', 'public_hash', 'public_ciphertext', 'stock_pending', 'hold_locked', 'reservation_deadline', 'split_mode']));
    }
};

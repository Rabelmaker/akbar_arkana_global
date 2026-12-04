<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', fn (Blueprint $t) => $t->string('phone_normalized', 16)->nullable()->index());
        DB::table('customers')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                $phone = preg_replace('/[\s().-]+/', '', $row->phone ?? '');
                if (str_starts_with($phone, '0')) {
                    $phone = '+62'.substr($phone, 1);
                } elseif (str_starts_with($phone, '62')) {
                    $phone = '+'.$phone;
                } elseif (str_starts_with($phone, '8')) {
                    $phone = '+62'.$phone;
                } DB::table('customers')->where('id', $row->id)->update(['phone_normalized' => preg_match('/^\+[1-9][0-9]{7,14}$/D', $phone) ? $phone : null]);
            }
        });
        Schema::create('loyalty_settings', function (Blueprint $t) {
            $t->foreignId('merchant_id')->primary()->constrained()->restrictOnDelete();
            $t->boolean('enabled')->default(false);
            $t->string('mode', 16)->default('fixed');
            $t->unsignedInteger('points')->default(1);
            $t->unsignedBigInteger('step_minor')->default(1000000);
            $t->unsignedBigInteger('minimum_minor')->default(0);
            $t->timestamps();
        });
        Schema::create('loyalty_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $t->foreignId('customer_id')->unique()->constrained()->restrictOnDelete();
            $t->string('phone', 16);
            $t->bigInteger('balance')->default(0);
            $t->timestamps();
            $t->unique(['merchant_id', 'phone']);
        });
        Schema::table('sales_promotions', function (Blueprint $t) {
            $t->string('issuance_mode', 16)->default('public');
            $t->unsignedInteger('point_cost')->default(0);
            $t->unsignedInteger('valid_days')->nullable()->default(30);
            $t->foreignId('reward_product_id')->nullable()->constrained('products')->restrictOnDelete();
            $t->foreignId('reward_variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
        });
        Schema::create('loyalty_vouchers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $t->foreignId('account_id')->constrained('loyalty_accounts')->restrictOnDelete();
            $t->foreignId('promotion_id')->constrained('sales_promotions')->restrictOnDelete();
            $t->string('code', 40)->unique();
            $t->json('terms');
            $t->unsignedInteger('point_cost');
            $t->string('status', 16)->default('available');
            $t->timestamp('expires_at')->nullable();
            $t->foreignId('order_id')->nullable()->constrained('sales_orders')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('loyalty_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('account_id')->constrained('loyalty_accounts')->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('order_id')->nullable()->constrained('sales_orders')->nullOnDelete();
            $t->foreignId('voucher_id')->nullable()->constrained('loyalty_vouchers')->nullOnDelete();
            $t->string('event', 24);
            $t->string('event_key', 100)->unique();
            $t->bigInteger('delta');
            $t->bigInteger('balance');
            $t->string('note', 500);
            $t->timestamp('created_at');
        });
        Schema::create('loyalty_actions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $t->string('request_id', 32);
            $t->string('hash', 64);
            $t->json('response');
            $t->timestamp('created_at');
            $t->unique(['merchant_id', 'request_id']);
        });
        Schema::table('sales_orders', function (Blueprint $t) {
            $t->json('loyalty_rule')->nullable();
            $t->string('customer_phone', 40)->nullable();
            $t->foreignId('reward_voucher_id')->nullable()->constrained('loyalty_vouchers')->restrictOnDelete();
        });
        Schema::table('sales_order_lines', fn (Blueprint $t) => $t->unsignedBigInteger('product_unit_minor')->nullable());
    }

    public function down(): void
    {
        Schema::table('sales_order_lines', fn (Blueprint $t) => $t->dropColumn('product_unit_minor'));
        Schema::table('sales_orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('reward_voucher_id');
            $t->dropColumn(['loyalty_rule', 'customer_phone']);
        });
        Schema::dropIfExists('loyalty_actions');
        Schema::dropIfExists('loyalty_entries');
        Schema::dropIfExists('loyalty_vouchers');
        Schema::table('sales_promotions', function (Blueprint $t) {
            $t->dropConstrainedForeignId('reward_product_id');
            $t->dropConstrainedForeignId('reward_variant_id');
            $t->dropColumn(['issuance_mode', 'point_cost', 'valid_days']);
        });
        Schema::dropIfExists('loyalty_accounts');
        Schema::dropIfExists('loyalty_settings');
        Schema::table('customers',fn (Blueprint $t) => $t->dropColumn('phone_normalized'));
    }
};

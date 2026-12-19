<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('account_type', 20)->default('owner');
            $t->timestamp('suspended_at')->nullable();
            $t->timestamp('deleted_at')->nullable();
        });
        Schema::table('subscription_plans', fn (Blueprint $t) => $t->string('period_unit', 10)->default('day'));
        Schema::table('tenant_subscriptions', fn (Blueprint $t) => $t->unsignedTinyInteger('billing_anchor')->nullable());
        Schema::table('referral_codes', fn (Blueprint $t) => $t->unsignedBigInteger('referrer_tenant_id')->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['account_type', 'suspended_at', 'deleted_at']));
        Schema::table('subscription_plans', fn (Blueprint $t) => $t->dropColumn('period_unit'));
        Schema::table('tenant_subscriptions', fn (Blueprint $t) => $t->dropColumn('billing_anchor'));
    }
};

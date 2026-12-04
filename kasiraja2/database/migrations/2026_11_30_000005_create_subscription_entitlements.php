<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('user_limit');
            $table->unsignedInteger('trial_days');
            $table->boolean('staff_invitations');
            $table->timestamps();
        });

        Schema::create('tenant_subscriptions', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });

        $plan = DB::table('subscription_plans')->insertGetId([
            ...config('subscription.bootstrap'),
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tenant_subscriptions')->insertUsing(
            ['tenant_id', 'subscription_plan_id', 'status', 'created_at', 'updated_at'],
            DB::table('tenants')->select('id')->selectRaw('? as plan_id, ? as status, ? as created_at, ? as updated_at', [$plan, 'active', now(), now()]),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_subscriptions');
        Schema::dropIfExists('subscription_plans');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['subscription_plans', 'platform_announcements', 'referral_codes'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->timestamp('deleted_at')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['subscription_plans', 'platform_announcements', 'referral_codes'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('deleted_at'));
        }
    }
};

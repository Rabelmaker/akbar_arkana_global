<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('platform_subscription_events', fn (Blueprint $table) => $table->index(['kind', 'created_at'], 'platform_events_kind_created'));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('platform_subscription_events', fn (Blueprint $table) => $table->dropIndex('platform_events_kind_created'));
    }
};

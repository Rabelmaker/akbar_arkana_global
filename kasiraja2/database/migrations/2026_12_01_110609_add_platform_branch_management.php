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
        Schema::table('merchants', function (Blueprint $table): void {
            $table->timestamp('archived_at')->nullable();
            $table->index(['tenant_id', 'archived_at']);
        });
        Schema::table('merchant_invitations', fn (Blueprint $table) => $table->boolean('platform_admin_invitation')->default(false));
        Schema::create('platform_management_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->string('action', 40);
            $table->json('before_snapshot')->nullable();
            $table->json('after_snapshot');
            $table->string('reason', 255)->nullable();
            $table->timestamp('created_at');
            $table->index(['merchant_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('platform_management_events');
        Schema::table('merchant_invitations', fn (Blueprint $table) => $table->dropColumn('platform_admin_invitation'));
        Schema::table('merchants', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'archived_at']);
            $table->dropColumn('archived_at');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('locale', 5)->default('id');
            $table->timestamps();
        });

        Schema::create('merchants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('timezone', 64);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('merchant_memberships', function (Blueprint $table): void {
            $table->foreignId('tenant_id');
            $table->foreignId('merchant_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['merchant_id', 'user_id']);
            $table->foreign(['tenant_id', 'merchant_id'])->references(['tenant_id', 'id'])->on('merchants')->cascadeOnDelete();
            $table->index(['user_id', 'tenant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_memberships');
        Schema::dropIfExists('merchants');
        Schema::dropIfExists('tenants');
    }
};

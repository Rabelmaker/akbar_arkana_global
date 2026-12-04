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
        Schema::create('public_menu_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $table->foreignId('table_id')->nullable()->constrained('dining_tables')->restrictOnDelete();
            $table->string('label', 100);
            $table->char('token_hash', 64)->unique();
            $table->text('token_ciphertext');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['merchant_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('public_menu_links');
    }
};

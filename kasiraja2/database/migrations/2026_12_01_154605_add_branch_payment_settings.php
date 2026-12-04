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
        Schema::table('merchants', function (Blueprint $table) {
            $table->string('bank_name', 100)->nullable();
            $table->string('bank_account_name', 120)->nullable();
            $table->string('bank_account_number', 40)->nullable();
            $table->string('payment_qr_key')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('merchants', fn (Blueprint $table) => $table->dropColumn(['bank_name', 'bank_account_name', 'bank_account_number', 'payment_qr_key']));
    }
};

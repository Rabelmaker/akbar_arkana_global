<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qris_payment_attempts', function (Blueprint $table) {
            $table->string('upload_request_id', 32)->nullable();
            $table->string('review_request_id', 32)->nullable();
            $table->string('review_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('qris_payment_attempts', fn (Blueprint $table) => $table->dropColumn(['upload_request_id', 'review_request_id', 'review_hash']));
    }
};

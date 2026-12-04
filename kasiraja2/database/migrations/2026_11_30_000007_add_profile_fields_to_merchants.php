<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchants', function (Blueprint $table): void {
            $table->string('address', 500)->nullable();
            $table->string('province', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('district', 100)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('whatsapp', 32)->nullable();
            $table->string('email', 254)->nullable();
            $table->string('website', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('merchants', static fn (Blueprint $table) => $table->dropColumn([
            'address', 'province', 'city', 'district', 'postal_code', 'phone', 'whatsapp', 'email', 'website',
        ]));
    }
};

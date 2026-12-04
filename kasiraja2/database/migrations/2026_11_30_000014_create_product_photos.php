<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_photos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('product_id');
            $table->uuid('photo_key')->unique();
            $table->index(['tenant_id', 'product_id', 'id']);
            $table->foreign(['tenant_id', 'product_id'])->references(['tenant_id', 'id'])->on('products')->cascadeOnDelete();
        });

        DB::table('product_photos')->insertUsing(
            ['tenant_id', 'product_id', 'photo_key'],
            DB::table('products')->whereNotNull('photo_key')->select('tenant_id', 'id', 'photo_key'),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('product_photos');
    }
};

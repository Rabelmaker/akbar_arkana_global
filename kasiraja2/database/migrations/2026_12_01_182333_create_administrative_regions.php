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
        Schema::create('administrative_regions', function (Blueprint $table) {
            $table->string('code', 8)->primary();
            $table->string('parent_code', 8)->nullable()->index();
            $table->string('level', 12);
            $table->string('name', 120);
            $table->foreign('parent_code')->references('code')->on('administrative_regions')->restrictOnDelete();
        });
        Schema::table('merchants', function (Blueprint $table) {
            foreach (['province_code', 'city_code', 'district_code'] as $field) {
                $table->string($field, 8)->nullable();
                $table->foreign($field)->references('code')->on('administrative_regions')->restrictOnDelete();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('merchants', function (Blueprint $table) {
            foreach (['province_code', 'city_code', 'district_code'] as $field) {
                $table->dropForeign([$field]);
                $table->dropColumn($field);
            }
        });
        Schema::dropIfExists('administrative_regions');
    }
};

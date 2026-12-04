<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_ai_settings', function (Blueprint $t) {
            $t->foreignId('merchant_id')->primary()->constrained('merchants')->cascadeOnDelete();
            $t->boolean('waiter_enabled')->default(true);
            $t->boolean('translations_enabled')->default(true);
            $t->unsignedInteger('daily_limit')->default(200);
            $t->timestamps();
        });
        Schema::create('ai_calls', function (Blueprint $t) {
            $t->id();
            $t->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $t->string('purpose', 24);
            $t->string('model', 100);
            $t->string('status', 20);
            $t->unsignedInteger('input_tokens')->default(0);
            $t->unsignedInteger('output_tokens')->default(0);
            $t->string('error_code', 32)->nullable();
            $t->timestamps();
            $t->index(['merchant_id', 'created_at']);
        });
        Schema::create('ai_translations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $t->char('source_hash', 64);
            $t->string('target_locale', 2);
            $t->text('translated_text');
            $t->timestamps();
            $t->unique(['merchant_id', 'source_hash', 'target_locale'], 'ai_translation_cache');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_translations');
        Schema::dropIfExists('ai_calls');
        Schema::dropIfExists('merchant_ai_settings');
    }
};

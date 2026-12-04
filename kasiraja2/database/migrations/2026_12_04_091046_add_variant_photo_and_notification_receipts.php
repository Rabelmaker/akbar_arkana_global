<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', fn (Blueprint $t) => $t->uuid('photo_key')->nullable());
        Schema::create('order_notification_receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('event_id')->constrained('order_status_events')->cascadeOnDelete();
            $t->timestamp('read_at');
            $t->unique(['user_id', 'event_id']);
        });
        Schema::table('store_guide_progress', function (Blueprint $t) {
            $t->string('step_key', 80)->nullable();
            $t->unsignedInteger('guide_version')->default(2);
            $t->boolean('finished')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('store_guide_progress', fn (Blueprint $t) => $t->dropColumn(['step_key', 'guide_version', 'finished']));
        Schema::dropIfExists('order_notification_receipts');
        Schema::table('product_variants', fn (Blueprint $t) => $t->dropColumn('photo_key'));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_events', function (Blueprint $t) {
            $t->id();
            $t->string('kind');
            $t->string('risk');
            $t->string('ip_key', 64)->index();
            $t->text('ip');
            $t->string('account_key', 64)->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('device');
            $t->text('location')->nullable();
            $t->string('route');
            $t->integer('status');
            $t->timestamp('created_at')->index();
        });
        Schema::create('security_incidents', function (Blueprint $t) {
            $t->id();
            $t->string('fingerprint', 64)->unique();
            $t->unsignedBigInteger('event_id')->index();
            $t->integer('hits')->default(0);
            $t->string('state')->default('open');
            $t->text('note')->nullable();
            $t->timestamp('updated_at')->index();
        });
        Schema::create('security_ip_blocks', function (Blueprint $t) {
            $t->string('ip_key', 64)->primary();
            $t->timestamp('expires_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['security_ip_blocks', 'security_incidents', 'security_events'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

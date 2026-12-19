<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('table_reservations', fn (Blueprint $table) => $table->json('schedule_proposal')->nullable());
        Schema::table('reservation_events', fn (Blueprint $table) => $table->json('details')->nullable());
    }

    public function down(): void
    {
        Schema::table('reservation_events', fn (Blueprint $table) => $table->dropColumn('details'));
        Schema::table('table_reservations', fn (Blueprint $table) => $table->dropColumn('schedule_proposal'));
    }
};

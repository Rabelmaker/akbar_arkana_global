<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->unsignedBigInteger('parent_scope')->storedAs('coalesce(parent_id, 0)');
            $table->char('code', 26);
            $table->string('name', 120);
            $table->string('name_key', 120);
            $table->string('name_en', 120)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'parent_scope', 'name_key'], 'product_categories_sibling_name_unique');
            $table->foreign(['tenant_id', 'parent_id'])->references(['tenant_id', 'id'])->on('product_categories');
        });

        $permission = DB::table('permissions')->insertGetId([
            'name' => 'products.categories.manage', 'guard_name' => 'web',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('role_has_permissions')->insertUsing(
            ['permission_id', 'role_id'],
            DB::table('roles')->where('name', 'admin')->where('guard_name', 'web')
                ->whereNotNull('merchant_id')->selectRaw('? as permission_id, id', [$permission]),
        );
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->where('name', 'products.categories.manage')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Schema::dropIfExists('product_categories');
    }
};

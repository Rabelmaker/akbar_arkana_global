<?php

namespace App\Domains\Tenancy;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateMerchant
{
    public function __construct(private MerchantAccess $access) {}

    public function forOwner(User $owner, int $tenant, string $name, string $timezone): int
    {
        return DB::transaction(function () use ($owner, $tenant, $name, $timezone) {
        DB::table('users')->where('id', $owner->id)->lockForUpdate()->firstOrFail();
        $record = DB::table('tenants')->where('id', $tenant)->lockForUpdate()->firstOrFail();
        if (! $record->is_sandbox) {
            abort_if($owner->account_type === 'marketing', 403, 'Akun marketing hanya menggunakan sandbox.');
            abort_if(DB::table('merchants')->join('tenants','tenants.id','=','merchants.tenant_id')
                ->where('tenants.owner_id',$owner->id)->where('tenants.is_sandbox',false)->exists(),409,'Satu admin hanya dapat memiliki satu toko. Daftar akun baru untuk toko lain.');
        }
        $now = now();
        $merchant = DB::table('merchants')->insertGetId([
            'tenant_id' => $tenant,
            'name' => $name,
            'timezone' => $timezone,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('merchant_memberships')->insert([
            'tenant_id' => $tenant,
            'merchant_id' => $merchant,
            'user_id' => $owner->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->access->provision($owner, $merchant, MerchantAccess::ADMIN);

        return $merchant;
        });
    }
}

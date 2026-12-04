<?php

namespace App\Domains\Tenancy;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateMerchant
{
    public function __construct(private MerchantAccess $access) {}

    public function forOwner(User $owner, int $tenant, string $name, string $timezone): int
    {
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
    }
}

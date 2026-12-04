<?php

namespace App\Domains\Operations;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class UniversalMenu
{
    public function ensure(int $merchant): object
    {
        return DB::transaction(function () use ($merchant) {
            DB::table('merchants')->where('id', $merchant)->lockForUpdate()->firstOrFail();
            $row = DB::table('public_menu_links')->where('merchant_id', $merchant)->where('default_slot', 1)->whereNull('revoked_at')->whereNull('deleted_at')->first();
            if ($row) {
                return $row;
            }
            DB::table('public_menu_links')->where('merchant_id', $merchant)->where('default_slot', 1)->update(['default_slot' => null]);
            $token = bin2hex(random_bytes(32));
            $id = DB::table('public_menu_links')->insertGetId(['merchant_id' => $merchant, 'default_slot' => 1, 'table_id' => null, 'label' => 'Menu universal', 'token_hash' => hash('sha256', $token), 'token_ciphertext' => Crypt::encryptString($token), 'created_at' => now(), 'updated_at' => now()]);

            return DB::table('public_menu_links')->where('id', $id)->firstOrFail();
        }, 3);
    }

    public function provision(Request $request, int $merchant)
    {
        app(CashAccess::class)->merchant($request, $merchant, 'merchant.settings.manage');
        $row = $this->ensure($merchant);

        return response()->json(['id' => $row->id]);
    }
}

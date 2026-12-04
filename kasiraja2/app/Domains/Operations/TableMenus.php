<?php

namespace App\Domains\Operations;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class TableMenus
{
    public function ensure(int $merchant, object $table): object
    {
        $link = DB::table('public_menu_links')->where('merchant_id', $merchant)->where('table_id', $table->id)->whereNull('revoked_at')->whereNull('deleted_at')->orderBy('id')->first();
        if ($link) {
            return $link;
        }
        $token = bin2hex(random_bytes(32));
        $id = DB::table('public_menu_links')->insertGetId(['merchant_id' => $merchant, 'table_id' => $table->id, 'label' => $table->name, 'token_hash' => hash('sha256', $token), 'token_ciphertext' => Crypt::encryptString($token), 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('public_menu_links')->where('id', $id)->firstOrFail();
    }

    public function provision(Request $r, int $merchant)
    {
        app(CashAccess::class)->merchant($r, $merchant, 'merchant.settings.manage');

        return DB::transaction(function () use ($r, $merchant) {
            app(CashAccess::class)->lock($r, $merchant, 'merchant.settings.manage');
            app(UniversalMenu::class)->ensure($merchant);
            foreach (DB::table('dining_tables')->where('merchant_id', $merchant)->whereNull('archived_at')->get() as $table) {
                $this->ensure($merchant, $table);
            }

            return response()->json(['ready' => true]);
        }, 3);
    }

    public function resource(object $link): array
    {
        return ['url' => url('/menu/'.Crypt::decryptString($link->token_ciphertext)), 'qr_url' => '/api/v1/menu-links/'.$link->merchant_id.'/'.$link->id.'/qr'];
    }
}

<?php

namespace App\Domains\Tenancy;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccountBranch
{
    public function assigned(Request $request, ?int $preferred = null): ?int
    {
        if ($request->user()->is_platform_admin) {
            return null;
        }

        return DB::transaction(function () use ($request, $preferred): ?int {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            if ($user->assigned_merchant_id !== null) {
                return (int) $user->assigned_merchant_id;
            }
            $memberships = DB::table('merchant_memberships as mm')->join('merchants as m', 'm.id', '=', 'mm.merchant_id')
                ->where('mm.user_id', $user->id);
            $selected = $preferred ?? $request->session()->get('merchant_id');
            $branch = ($selected ? (clone $memberships)->where('m.id', $selected)->value('m.id') : null)
                ?? $memberships->orderBy('m.name')->orderBy('m.id')->value('m.id');
            if ($branch !== null) {
                DB::table('users')->where('id', $user->id)->update(['assigned_merchant_id' => $branch]);
            }

            return $branch === null ? null : (int) $branch;
        }, 3);
    }

    public function claim(User $user, int $branch): void
    {
        if ($user->is_platform_admin) {
            return;
        }
        $record = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
        $existing = $record->assigned_merchant_id ?? DB::table('merchant_memberships')->where('user_id', $user->id)->where('merchant_id', '!=', $branch)->value('merchant_id');
        abort_if($existing !== null && (int) $existing !== $branch, 409, 'Akun sudah terikat ke toko lain. Gunakan akun berbeda untuk toko ini.');
        DB::table('users')->where('id', $user->id)->update(['assigned_merchant_id' => $branch]);
    }
}

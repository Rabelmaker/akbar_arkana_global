<?php

namespace App\Domains\Operations;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DemoReset
{
    public function targets()
    {
        return DB::table('tenants as t')->join('users as u', 'u.id', '=', 't.owner_id')->where('u.is_demo_account', true)->where(fn ($q) => $q->where('t.name', 'KasirAja Demo')->orWhere('t.is_sandbox', true))->whereExists(fn ($q) => $q->selectRaw('1')->from('merchants as m')->whereColumn('m.tenant_id', 't.id')->whereNull('m.archived_at'))->get(['t.id', 't.name', 't.owner_id', 't.is_sandbox']);
    }

    public function token(): string
    {
        return 'RESET-DEMO-'.substr(hash('sha256', json_encode($this->targets()->pluck('id')->all())), 0, 12);
    }

    public function reset(string $confirmation): void
    {
        abort_unless(app()->environment('local', 'testing'), 403);
        DB::transaction(function () use ($confirmation) {
            abort_unless(hash_equals($this->token(), $confirmation), 422, 'Konfirmasi tidak cocok dengan pratinjau target.');
            foreach ($this->targets() as $tenant) {
                $locked = DB::table('tenants')->where('id', $tenant->id)->lockForUpdate()->firstOrFail();
                abort_unless(User::whereKey($locked->owner_id)->where('is_demo_account', true)->exists(), 403);
                $archive = User::create(['name' => 'Arsip fixture sintetis', 'email' => 'archive-'.Str::uuid().'@example.invalid', 'password' => Str::random(64), 'is_demo_account' => true]);
                $archive->forceFill(['is_demo_account' => true])->save();
                DB::table('platform_audits')->insert(['user_id' => null, 'action' => 'demo.reset', 'details' => json_encode(['tenant_id' => $tenant->id, 'archive_owner_id' => $archive->id, 'method' => 'archive_and_rebuild']), 'created_at' => now()]);
                $shops = DB::table('merchants')->where('tenant_id', $tenant->id)->pluck('id');
                $members = DB::table('merchant_memberships as mm')->join('users as u', 'u.id', '=', 'mm.user_id')->join('merchants as m', 'm.id', '=', 'mm.merchant_id')->whereIn('mm.merchant_id', $shops)->where('u.is_demo_account', true)->get(['u.id', 'u.assigned_merchant_id', 'm.id as merchant_id', 'm.name']);
                foreach ($members->groupBy('id') as $id => $memberships) {
                    $user = User::find($id);
                    $entries = [];
                    foreach ($memberships as $membership) {
                        $role = DB::table('model_has_roles as mr')->join('roles as role', 'role.id', '=', 'mr.role_id')->where('mr.model_id', $id)->where('role.merchant_id', $membership->merchant_id)->where('role.name', 'admin')->exists() ? 'admin' : 'staff';
                        $entries[] = ['name' => $membership->name, 'role' => $role];
                    }$preferred = $memberships->firstWhere('merchant_id', $user->assigned_merchant_id)?->name ?? $memberships->first()->name;
                    DB::table('platform_settings')->updateOrInsert(['key' => 'demo-rebind-'.$id], ['value' => json_encode(['user_id' => $id, 'preferred' => $preferred, 'memberships' => $entries]), 'created_at' => now(), 'updated_at' => now()]);
                }
                DB::table('users')->whereIn('assigned_merchant_id', $shops)->update(['assigned_merchant_id' => null]);
                DB::table('merchants')->whereIn('id', $shops)->update(['archived_at' => now()]);
                DB::table('public_menu_links')->whereIn('merchant_id', $shops)->update(['revoked_at' => now()]);
                DB::table('tenants')->where('id', $tenant->id)->update(['owner_id' => $archive->id, 'name' => 'Arsip demo '.$tenant->id.' · '.now()->format('YmdHis')]);
                DB::table('tenant_subscriptions')->where('tenant_id', $tenant->id)->update(['status' => 'cancelled', 'ends_at' => now()]);
            }
        });
    }
}

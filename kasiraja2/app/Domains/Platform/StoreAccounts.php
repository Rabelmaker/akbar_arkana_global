<?php

namespace App\Domains\Platform;

use App\Models\User;
use App\Support\PageSize;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class StoreAccounts
{
    public function index(Request $r)
    {
        app(PlatformSettings::class)->authorize($r);
        $d = $r->validate(['q' => 'nullable|string|max:120', 'status' => 'nullable|in:active,suspended,archived,deleted']);

        return DB::table('merchants as m')->join('tenants as t', 't.id', '=', 'm.tenant_id')->join('users as u', 'u.id', '=', 't.owner_id')
            ->where('t.is_sandbox', false)
            ->when($d['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q->where('m.name', 'like', "%$term%")->orWhere('u.email', 'like', "%$term%")->orWhere('u.name', 'like', "%$term%")))
            ->when(($d['status'] ?? 'active') === 'active', fn ($q) => $q->whereNull('m.archived_at')->whereNull('u.deleted_at')->whereNull('u.suspended_at'))
            ->when(($d['status'] ?? '') === 'suspended', fn ($q) => $q->whereNotNull('u.suspended_at')->whereNull('u.deleted_at'))
            ->when(($d['status'] ?? '') === 'archived', fn ($q) => $q->whereNotNull('m.archived_at')->whereNull('u.deleted_at'))
            ->when(($d['status'] ?? '') === 'deleted', fn ($q) => $q->whereNotNull('u.deleted_at'))
            ->select('m.id', 'm.tenant_id', 'm.name', 'm.timezone', 'm.archived_at', 'u.id as owner_id', 'u.name as owner', 'u.email', 'u.suspended_at', 'u.deleted_at')
            ->selectSub(DB::table('merchant_memberships')->selectRaw('count(*)')->whereColumn('merchant_id', 'm.id'), 'members')
            ->orderBy('m.name')->paginate(PageSize::get());
    }

    public function update(Request $r, int $user)
    {
        app(PlatformSettings::class)->authorize($r);
        $d = $r->validate(['action' => 'required|in:edit,suspend,resume,archive,delete', 'name' => 'required_if:action,edit|string|max:150', 'email' => 'required_if:action,edit|email|max:254',
            'role_id' => 'nullable|integer', 'reason' => 'required|string|max:300', 'password' => 'required|current_password']);

        return DB::transaction(function () use ($r, $user, $d) {
            $target = User::whereKey($user)->lockForUpdate()->firstOrFail();
            abort_if($target->is_platform_admin || $target->id === $r->user()->id, 403);
            $tenant = DB::table('tenants')->where('owner_id', $user)->where('is_sandbox', false)->lockForUpdate()->first();
            abort_if($target->deleted_at && $d['action'] !== 'delete',410,'Akun sudah dihapus.');
            $before = $target->only(['name', 'email', 'suspended_at', 'deleted_at']);
            if ($d['action'] === 'edit') {
                abort_if(User::where('id', '!=', $user)->where('email', $d['email'])->exists(), 409, 'Email sudah digunakan.');
                if ($target->email !== $d['email']) $target->email_verified_at=null;
                $target->forceFill(['name' => $d['name'], 'email' => $d['email']]);
                if (! empty($d['role_id'])) {
                    abort_if($tenant !== null, 422, 'Peran admin pemilik tidak dapat diganti.');
                    $merchant = DB::table('merchant_memberships')->where('user_id', $user)->value('merchant_id');
                    $role = Role::where('merchant_id', $merchant)->where('name', '!=', 'admin')->findOrFail($d['role_id']);
                    $previous = getPermissionsTeamId();
                    setPermissionsTeamId($merchant);
                    try {
                        $target->unsetRelation('roles')->syncRoles([$role]);
                    } finally {
                        setPermissionsTeamId($previous);
                    }
                }
            } else {
                $target->suspended_at = $d['action'] === 'resume' ? null : now();
                if ($d['action'] === 'delete') {
                    $target->deleted_at = now();
                }
                if ($tenant) {
                    DB::table('tenants')->where('id', $tenant->id)->update(['suspended_at' => $d['action'] === 'resume' ? null : now()]);
                    if ($d['action'] === 'resume') {
                        DB::table('merchants')->where('tenant_id', $tenant->id)->update(['archived_at' => null]);
                    }
                    if (in_array($d['action'], ['archive', 'delete'])) {
                        DB::table('merchants')->where('tenant_id', $tenant->id)->update(['archived_at' => now()]);
                    }
                }
                DB::table('sessions')->where('user_id', $user)->delete();
                $target->setRememberToken(null);
            }
            $target->save();
            app(PlatformSettings::class)->audit($r->user()->id,'account.'.$d['action'],['user_id' => $user, 'reason' => $d['reason'], 'before' => $before]);

            return ['ok' => true];
        });
    }
}

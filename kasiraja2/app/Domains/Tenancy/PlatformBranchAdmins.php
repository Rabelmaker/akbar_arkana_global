<?php

namespace App\Domains\Tenancy;

use App\Domains\Subscription\TenantEntitlements;
use App\Models\User;
use App\Support\PageSize;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class PlatformBranchAdmins
{
    public function __construct(private StaffDelegation $teams, private MerchantAccess $access, private TenantEntitlements $entitlements, private PlatformManagementAudit $audit) {}

    private function branch(Request $request, int $branch): object
    {
        abort_unless($request->user()?->is_platform_admin, 403);

        return DB::table('merchants as m')->join('tenants as t', 't.id', '=', 'm.tenant_id')->where('m.id', $branch)
            ->firstOrFail(['m.*', 't.owner_id', 't.name as tenant_name']);
    }

    private function lock(Request $request, int $branch): object
    {
        $record = $this->branch($request, $branch);
        DB::table('tenants')->where('id', $record->tenant_id)->lockForUpdate()->firstOrFail();
        DB::table('merchants')->where('id', $branch)->lockForUpdate()->firstOrFail();
        $record = $this->branch($request, $branch);
        abort_if($record->archived_at, 409, 'Pulihkan toko sebelum mengelola admin.');

        return $record;
    }

    public function index(Request $request, int $branch)
    {
        $record = $this->branch($request, $branch);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:150'], 'page' => ['nullable', 'integer', 'min:1'], 'invite_page' => ['nullable', 'integer', 'min:1']]);
        $adminRole = Role::where('merchant_id', $branch)->where('name', MerchantAccess::ADMIN)->where('guard_name', 'web')->value('id');
        $rows = DB::table('merchant_memberships as mm')->join('users as u', 'u.id', '=', 'mm.user_id')->where('mm.merchant_id', $branch)->where('mm.tenant_id', $record->tenant_id)
            ->when($data['search'] ?? '', fn ($q, $term) => $q->where(fn ($q) => $q->where('u.name', 'like', '%'.$term.'%')->orWhere('u.email', 'like', '%'.$term.'%')))
            ->select('u.id', 'u.name', 'u.email', 'u.is_platform_admin')
            ->selectSub(DB::table('model_has_roles')->selectRaw('COUNT(*)')->whereColumn('model_id', 'u.id')->where('model_type', User::class)->where('merchant_id', $branch)->where('role_id', $adminRole), 'is_admin')
            ->orderBy('u.name')->orderBy('u.id')->paginate(PageSize::get());
        $rows->through(fn ($row) => ['id' => $row->id, 'name' => $row->name, 'email' => $row->email, 'is_admin' => (bool) $row->is_admin, 'protected' => (int) $row->id === (int) $record->owner_id || (bool) $row->is_platform_admin]);
        $invitations = DB::table('merchant_invitations')->where('merchant_id', $branch)->where('platform_admin_invitation', true)
            ->select('id', 'email', 'expires_at', 'accepted_at', 'revoked_at')->orderByDesc('id')->paginate(PageSize::get('invite_per_page'), ['*'], 'invite_page');
        $invitations->through(fn ($row) => [...(array) $row, 'status' => $row->accepted_at ? 'Diterima' : ($row->revoked_at ? 'Dicabut' : (now()->gte($row->expires_at) ? 'Kedaluwarsa' : 'Menunggu'))]);

        return response()->json(['branch' => $record, 'members' => $rows, 'invitations' => $invitations])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, int $branch, int $user)
    {
        $this->branch($request, $branch);
        $data = $request->validate(['granted' => ['required', 'boolean'], 'reason' => ['required', 'string', 'max:255']]);

        return DB::transaction(function () use ($request, $branch, $user, $data) {
            $record = $this->lock($request, $branch);
            abort_unless(DB::table('merchant_memberships')->where('tenant_id', $record->tenant_id)->where('merchant_id', $branch)->where('user_id', $user)->exists(), 404);
            $target = User::findOrFail($user);
            abort_if((int) $target->id === (int) $record->owner_id || $target->is_platform_admin, 403, 'Akses pemilik dan Super Admin dilindungi.');
            $this->teams->withinMerchant($target, $branch, function () use ($target, $record, $branch, $request, $data): void {
                $before = $target->hasRole(MerchantAccess::ADMIN);
                if ($before === (bool) $data['granted']) {
                    return;
                }
                if ($data['granted']) {
                    app(AccountBranch::class)->claim($target, $branch);
                    $this->access->provision($target, $branch, MerchantAccess::ADMIN);
                } else {
                    $target->removeRole(MerchantAccess::ADMIN);
                    if ($target->roles()->count() === 0) {
                        $this->access->provision($target, $branch, MerchantAccess::STAFF);
                    }
                }
                $this->audit->record($request, $record, $data['granted'] ? 'admin_granted' : 'admin_revoked', ['user_id' => $target->id, 'admin' => $before], ['user_id' => $target->id, 'email' => $target->email, 'admin' => (bool) $data['granted']], $data['reason']);
            });

            return response()->json(['message' => 'Hak admin toko diperbarui.']);
        }, 3);
    }

    public function invite(Request $request, int $branch)
    {
        $this->branch($request, $branch);
        $data = $request->validate(['email' => ['required', 'email', 'max:254']]);
        $email = Str::lower($data['email']);
        $token = Str::random(64);

        return DB::transaction(function () use ($request, $branch, $email, $token) {
            $record = $this->lock($request, $branch);
            abort_if(User::where('email', $email)->where('is_platform_admin', true)->exists(), 409, 'Akun Super Admin tidak ditambahkan melalui undangan toko.');
            abort_if(DB::table('merchant_memberships as mm')->join('users', 'users.id', '=', 'mm.user_id')->where('mm.merchant_id', $branch)->where('users.email', $email)->exists(), 409, 'Pengguna sudah menjadi anggota. Gunakan penugasan admin.');
            abort_if(User::where('email', $email)->whereNotNull('assigned_merchant_id')->where('assigned_merchant_id', '!=', $branch)->exists(), 409, 'Akun sudah terikat ke toko lain.');
            $this->entitlements->authorizeInvitation($record->tenant_id, $email);
            $role = Role::where('merchant_id', $branch)->where('name', MerchantAccess::ADMIN)->where('guard_name', 'web')->firstOrFail();
            DB::table('merchant_invitations')->where('merchant_id', $branch)->where('email', $email)->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
            $id = DB::table('merchant_invitations')->insertGetId(['merchant_id' => $branch, 'inviter_id' => $request->user()->id, 'role_id' => $role->id, 'email' => $email, 'token_hash' => hash('sha256', $token),
                'platform_admin_invitation' => true, 'expires_at' => now()->addDays(7), 'created_at' => now(), 'updated_at' => now()]);
            $this->audit->record($request, $record, 'admin_invited', null, ['invitation_id' => $id, 'email' => $email]);

            return response()->json(['path' => '/invite#'.$token], 201);
        }, 3);
    }

    public function revoke(Request $request, int $branch, int $invitation)
    {
        $this->branch($request, $branch);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        return DB::transaction(function () use ($request, $branch, $invitation, $data) {
            $record = $this->lock($request, $branch);
            $invite = DB::table('merchant_invitations')->where('merchant_id', $branch)->where('platform_admin_invitation', true)->where('id', $invitation)->lockForUpdate()->firstOrFail();
            abort_if($invite->accepted_at, 409, 'Undangan sudah diterima. Gunakan pencabutan hak admin.');
            if (! $invite->revoked_at) {
                DB::table('merchant_invitations')->where('id', $invitation)->update(['revoked_at' => now(), 'updated_at' => now()]);
                $this->audit->record($request, $record, 'admin_invitation_revoked', ['invitation_id' => $invite->id, 'email' => $invite->email, 'revoked' => false], ['revoked' => true], $data['reason']);
            }

            return response()->json(['message' => 'Undangan dicabut.']);
        }, 3);
    }
}

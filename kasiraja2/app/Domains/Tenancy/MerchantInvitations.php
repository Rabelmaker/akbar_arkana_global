<?php

namespace App\Domains\Tenancy;

use App\Domains\Subscription\TenantEntitlements;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class MerchantInvitations
{
    public function __construct(private StaffDelegation $access, private TenantEntitlements $entitlements) {}

    public function index(Request $request, MerchantContext $context): JsonResponse
    {
        $merchant = $context->active($request);
        abort_if($merchant === null, 403);
        $granted = $this->access->permissions($request->user(), $merchant->id);
        $roles = Role::query()->where('merchant_id', $merchant->id)->where('name', '!=', MerchantAccess::ADMIN)
            ->with('permissions')->orderBy('name')->get()
            ->filter(fn (Role $role) => $this->access->allows($role, $granted))
            ->map(fn (Role $role) => $role->only('id', 'name'))->values();

        return response()->json(['roles' => $roles, 'quota' => $this->entitlements->staffQuota($merchant->tenant_id)]);
    }

    public function store(Request $request, MerchantContext $context): JsonResponse
    {
        $merchant = $context->active($request);
        abort_if($merchant === null, 403);
        $granted = $this->access->permissions($request->user(), $merchant->id);
        $data = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'role_id' => ['required', 'integer', 'min:1'],
        ]);
        $email = Str::lower($data['email']);
        $token = Str::random(64);

        DB::transaction(function () use ($merchant, $data, $email, $token, $request): void {
            DB::table('tenants')->where('id', $merchant->tenant_id)->lockForUpdate()->firstOrFail();
            DB::table('merchants')->where('id', $merchant->id)->lockForUpdate()->firstOrFail();
            $granted = $this->access->permissions($request->user(), $merchant->id);
            $role = Role::query()->where('merchant_id', $merchant->id)->with('permissions')->findOrFail($data['role_id']);
            abort_unless($this->access->allows($role, $granted), 403);
            abort_if(DB::table('merchant_memberships')->join('users', 'users.id', '=', 'merchant_memberships.user_id')
                ->where('merchant_memberships.merchant_id', $merchant->id)->where('users.email', $email)->exists(), 409);

            abort_if(User::where('email', $email)->whereNotNull('assigned_merchant_id')->where('assigned_merchant_id', '!=', $merchant->id)->exists(), 409, 'Akun sudah terikat ke toko lain.');
            $this->entitlements->authorizeInvitation($merchant->tenant_id, $email);

            DB::table('merchant_invitations')->where('merchant_id', $merchant->id)->where('email', $email)
                ->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
            DB::table('merchant_invitations')->insert([
                'merchant_id' => $merchant->id,
                'inviter_id' => $request->user()->getKey(),
                'role_id' => $role->id,
                'email' => $email,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(7),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return response()->json(['path' => '/invite#'.$token], 201);
    }

    public function accept(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:64', 'alpha_num:ascii']]);
        $hash = hash('sha256', $data['token']);
        $merchantId = DB::table('merchant_invitations')->where('token_hash', $hash)->value('merchant_id');
        abort_if($merchantId === null, 404);
        $user = $request->user();
        $tenantId = DB::table('merchants')->where('id', $merchantId)->value('tenant_id');
        abort_if($tenantId === null, 404);

        DB::transaction(function () use ($request, $hash, $merchantId, $user, $tenantId): void {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
            $merchant = DB::table('merchants')->where('id', $merchantId)->lockForUpdate()->first();
            abort_if($merchant === null || $merchant->archived_at !== null, 404);
            $invitation = DB::table('merchant_invitations')->where('token_hash', $hash)->lockForUpdate()->first();
            abort_if($invitation === null || $invitation->email !== Str::lower($user->email), 404);
            abort_if($invitation->accepted_at !== null || $invitation->revoked_at !== null || now()->gte($invitation->expires_at), 410);
            abort_if(DB::table('roles')->where('id',$invitation->role_id)->value('name') === MerchantAccess::ADMIN,410,'Undangan admin sudah tidak berlaku.');
            $inviter = User::query()->findOrFail($invitation->inviter_id);
            $role = Role::query()->where('merchant_id', $merchantId)->with('permissions')->findOrFail($invitation->role_id);
            if ($invitation->platform_admin_invitation) {
                abort_unless($inviter->is_platform_admin && ! $user->is_platform_admin && $role->name === MerchantAccess::ADMIN && $role->guard_name === 'web', 403);
            } else {
                $granted = $this->access->permissions($inviter, $merchantId);
                abort_unless($this->access->allows($role, $granted), 403);
            }
            abort_if(DB::table('merchant_memberships')->where('merchant_id', $merchantId)->where('user_id', $user->id)->exists(), 409);

            $this->entitlements->authorizeInvitation($tenantId, $invitation->email);

            app(AccountBranch::class)->claim($user, (int) $merchantId);

            DB::table('merchant_memberships')->insert([
                'tenant_id' => $merchant->tenant_id,
                'merchant_id' => $merchantId,
                'user_id' => $user->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->access->withinMerchant($user, $merchantId, fn () => $user->assignRole($role));
            DB::table('merchant_invitations')->where('id', $invitation->id)
                ->update(['accepted_at' => now(), 'updated_at' => now()]);
            if ($invitation->platform_admin_invitation) {
                app(PlatformManagementAudit::class)->record($request, $merchant, 'admin_invitation_accepted', null, ['invitation_id' => $invitation->id, 'user_id' => $user->id, 'email' => $user->email]);
            }
        }, attempts: 3);

        $request->session()->put('merchant_id', $merchantId);

        return response()->json(['merchant_id' => $merchantId]);
    }
}

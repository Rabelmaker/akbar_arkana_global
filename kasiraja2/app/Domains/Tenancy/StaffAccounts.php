<?php

namespace App\Domains\Tenancy;

use App\Concerns\PasswordValidationRules;
use App\Domains\Subscription\TenantEntitlements;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class StaffAccounts
{
    use PasswordValidationRules;

    public function store(Request $request, MerchantContext $context)
    {
        $merchant = $context->active($request);
        abort_unless($merchant, 403);
        $access = app(StaffDelegation::class);
        $access->permissions($request->user(), $merchant->id);
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'email' => ['required', 'email', 'max:254'], 'password' => $this->passwordRules(), 'role_id' => ['required', 'integer', 'min:1']]);
        $email = Str::lower(trim($data['email']));
        $user = DB::transaction(function () use ($request, $merchant, $access, $data, $email) {
            DB::table('tenants')->where('id', $merchant->tenant_id)->lockForUpdate()->firstOrFail();
            DB::table('merchants')->where('id', $merchant->id)->lockForUpdate()->firstOrFail();
            $granted = $access->permissions($request->user(), $merchant->id);
            $role = Role::where('merchant_id', $merchant->id)->with('permissions')->findOrFail($data['role_id']);
            abort_unless($access->allows($role, $granted), 403);
            abort_if(User::whereRaw('LOWER(email) = ?', [$email])->exists(), 409, 'Email sudah digunakan. Gunakan email lain untuk akun staf baru.');
            app(TenantEntitlements::class)->authorizeInvitation($merchant->tenant_id, $email);
            $user = User::create(['name' => $data['name'], 'email' => $email, 'password' => $data['password']]);
            app(AccountBranch::class)->claim($user, $merchant->id);
            DB::table('merchant_memberships')->insert(['tenant_id' => $merchant->tenant_id, 'merchant_id' => $merchant->id, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            $access->withinMerchant($user, $merchant->id, fn () => $user->assignRole($role));
            DB::table('merchant_invitations')->where('merchant_id', $merchant->id)->where('email', $email)->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);

            return $user;
        }, 3);

        return response()->json(['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'merchant_id' => $merchant->id], 201);
    }
}

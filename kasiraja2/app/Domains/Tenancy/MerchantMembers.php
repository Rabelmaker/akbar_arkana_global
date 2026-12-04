<?php

namespace App\Domains\Tenancy;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class MerchantMembers
{
    use PasswordValidationRules;

    public function __construct(private MerchantContext $context, private StaffDelegation $access) {}

    public function index(Request $request): JsonResponse
    {
        $merchant = $this->merchant($request);
        $actor = $request->user();
        $granted = $this->access->permissions($actor, $merchant->id);
        $owner = $this->owner($merchant->tenant_id);

        $members = $this->access->withinMerchant($actor, $merchant->id, function () use ($merchant, $owner, $actor, $granted) {
            return $this->members($merchant->id)->with(['roles.permissions', 'permissions'])->orderBy('name')->get()
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'roles' => $user->roles->map(fn (Role $role) => $role->only('id', 'name'))->values(),
                    'editable' => $this->canManage($user, $actor, $owner, $granted),
                ]);
        });

        return response()->json(['members' => $members]);
    }

    public function update(Request $request, int $member): JsonResponse
    {
        $data = $request->validate(['role_id' => ['required', 'integer', 'min:1'], 'name' => ['sometimes', 'required', 'string', 'max:150'], 'email' => ['sometimes', 'required', 'email', 'max:254'], 'password' => ['sometimes', ...$this->passwordRules()]]);

        return $this->change($request, $member, $data['role_id'], $data);
    }

    public function destroy(Request $request, int $member): JsonResponse
    {
        return $this->change($request, $member);
    }

    private function change(Request $request, int $member, ?int $roleId = null, array $data = []): JsonResponse
    {
        $merchant = $this->merchant($request);
        $actor = $request->user();
        $this->access->permissions($actor, $merchant->id);

        DB::transaction(function () use ($merchant, $actor, $member, $roleId, $data): void {
            DB::table('merchants')->where('id', $merchant->id)->lockForUpdate()->firstOrFail();
            $granted = $this->access->permissions($actor, $merchant->id);
            $owner = $this->owner($merchant->tenant_id);
            $target = $this->members($merchant->id)->findOrFail($member);

            $this->access->withinMerchant($target, $merchant->id, function () use ($target, $actor, $owner, $granted, $merchant, $roleId, $data): void {
                $target->load(['roles.permissions', 'permissions']);
                abort_unless($this->canManage($target, $actor, $owner, $granted), 403);

                if ($roleId !== null) {
                    $role = Role::query()->where('merchant_id', $merchant->id)->with('permissions')->findOrFail($roleId);
                    abort_unless($this->access->allows($role, $granted), 403);
                    if (isset($data['email'])) {
                        $email = mb_strtolower(trim($data['email']));
                        abort_if(User::whereRaw('LOWER(email) = ?', [$email])->where('id', '!=', $target->id)->exists(), 409, 'Email sudah digunakan.');
                        $target->email = $email;
                    }
                    if (isset($data['name'])) {
                        $target->name = $data['name'];
                    }
                    if (isset($data['password'])) {
                        $target->password = $data['password'];
                        $target->remember_token = null;
                    }
                    $target->save();
                    $target->syncRoles([$role]);

                    return;
                }

                $target->syncRoles([]);
                $target->syncPermissions([]);
                DB::table('merchant_memberships')->where('merchant_id', $merchant->id)->where('user_id', $target->id)->delete();
            });
        }, attempts: 3);

        return response()->json(null, 204);
    }

    private function canManage(User $target, User $actor, int $owner, array $granted): bool
    {
        return $target->id !== $actor->id
            && $target->id !== $owner
            && ! $target->is_platform_admin
            && $target->roles->every(fn (Role $role) => $this->access->allows($role, $granted))
            && $target->permissions->pluck('name')->diff($granted)->isEmpty();
    }

    private function owner(int $tenant): int
    {
        return DB::table('tenants')->where('id', $tenant)->value('owner_id');
    }

    private function members(int $merchant): Builder
    {
        return User::query()->whereIn('id', DB::table('merchant_memberships')->select('user_id')->where('merchant_id', $merchant));
    }

    private function merchant(Request $request): object
    {
        $merchant = $this->context->active($request);
        abort_if($merchant === null, 403);

        return $merchant;
    }
}

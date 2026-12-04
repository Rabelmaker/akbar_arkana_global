<?php

namespace App\Domains\Tenancy;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class MerchantRoles
{
    public function index(Request $request, MerchantContext $context): JsonResponse
    {
        return $this->authorized($request, $context, function (int $merchant, array $granted): JsonResponse {
            $roles = Role::query()->where('merchant_id', $merchant)->with('permissions')->orderBy('name')->get();

            return response()->json([
                'roles' => $roles->map(fn (Role $role) => $this->resource($role, $granted)),
                'permissions' => array_values(array_intersect(ActionPermissions::all(), $granted)),
                'permission_groups' => config('merchant_permissions'),
            ]);
        });
    }

    public function store(Request $request, MerchantContext $context): JsonResponse
    {
        return $this->save($request, $context);
    }

    public function update(Request $request, MerchantContext $context, int $role): JsonResponse
    {
        return $this->save($request, $context, $role);
    }

    private function save(Request $request, MerchantContext $context, ?int $id = null): JsonResponse
    {
        return $this->authorized($request, $context, function (int $merchant, array $granted) use ($request, $id): JsonResponse {
            return DB::transaction(function () use ($request, $merchant, $granted, $id): JsonResponse {
                DB::table('merchants')->where('id', $merchant)->lockForUpdate()->first();
                $role = $id === null
                    ? new Role(['merchant_id' => $merchant, 'guard_name' => 'web'])
                    : Role::query()->where('merchant_id', $merchant)->with('permissions')->findOrFail($id);
                abort_unless($id === null || $this->editable($role, $granted), 403);

                $unique = Rule::unique('roles', 'name')->where('merchant_id', $merchant)->where('guard_name', 'web');
                if ($id !== null) {
                    $unique->ignore($id);
                }
                $data = $request->validate([
                    'name' => ['required', 'string', 'max:80', 'not_regex:/^(admin|staff)$/i', $unique],
                    'permissions' => ['present', 'array', 'list', 'max:'.count(MerchantAccess::permissions())],
                    'permissions.*' => ['required', 'string', 'distinct', Rule::in($granted)],
                ]);
                $role->name = $data['name'];
                $role->save();
                $role->syncPermissions($data['permissions']);

                return response()->json($this->resource($role->load('permissions'), $granted), $id === null ? 201 : 200);
            });
        });
    }

    public function destroy(Request $request, MerchantContext $context, int $role): JsonResponse
    {
        return $this->authorized($request, $context, function (int $merchant, array $granted) use ($role): JsonResponse {
            return DB::transaction(function () use ($merchant, $granted, $role): JsonResponse {
                DB::table('merchants')->where('id', $merchant)->lockForUpdate()->first();
                $record = Role::query()->where('merchant_id', $merchant)->with('permissions')->findOrFail($role);
                abort_unless($this->editable($record, $granted), 403);
                abort_if(DB::table('model_has_roles')->where('role_id', $record->id)->exists(), 409);
                $record->delete();

                return response()->json(null, 204);
            });
        });
    }

    private function authorized(Request $request, MerchantContext $context, Closure $operation): JsonResponse
    {
        $merchant = $context->active($request);
        abort_if($merchant === null, 403);
        $user = $request->user();
        $previous = getPermissionsTeamId();
        setPermissionsTeamId($merchant->id);
        $user->unsetRelation('roles')->unsetRelation('permissions');
        try {
            $names = $user->getAllPermissions()->pluck('name')->all();
            abort_unless(ActionPermissions::allows($request, $user, 'roles.manage'), 403);
            foreach ($names as $name) {
                if ($name === 'pos.use') {
                    continue;
                }
                $names = [...$names, ...ActionPermissions::legacy($name)];
            }
            $names = array_values(array_unique($names));

            return $operation($merchant->id, array_values(array_intersect(MerchantAccess::permissions(), $names)));
        } finally {
            $user->unsetRelation('roles')->unsetRelation('permissions');
            setPermissionsTeamId($previous);
        }
    }

    private function editable(Role $role, array $granted): bool
    {
        return ! in_array($role->name, [MerchantAccess::ADMIN, MerchantAccess::STAFF], true)
            && $role->permissions->pluck('name')->diff($granted)->isEmpty();
    }

    private function resource(Role $role, array $granted): array
    {
        return [
            'id' => $role->id,
            'name' => $role->name,
            'permissions' => $role->permissions->pluck('name')->flatMap(fn ($name) => $name === 'pos.use' ? [$name] : [$name, ...ActionPermissions::legacy($name)])->unique()->filter(fn ($name) => in_array($name, ActionPermissions::all(), true))->sort()->values(),
            'editable' => $this->editable($role, $granted),
        ];
    }
}

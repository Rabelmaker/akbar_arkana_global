<?php

namespace App\Domains\Tenancy;

use App\Domains\Subscription\TenantEntitlements;
use App\Models\User;
use App\Support\PageSize;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlatformBranches
{
    public function __construct(private MerchantLifecycle $lifecycle, private PlatformManagementAudit $audit) {}

    public function index(Request $request)
    {
        abort_unless($request->user()?->is_platform_admin, 403);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:150'], 'page' => ['nullable', 'integer', 'min:1']]);

        return DB::table('merchants as m')->join('tenants as t', 't.id', '=', 'm.tenant_id')->where('t.is_sandbox',false)->join('users as owner', 'owner.id', '=', 't.owner_id')
            ->when($data['search'] ?? '', fn ($q, $term) => $q->where(fn ($q) => $q->where('m.name', 'like', '%'.$term.'%')->orWhere('t.name', 'like', '%'.$term.'%')->orWhere('owner.email', 'like', '%'.$term.'%')))
            ->select('m.id', 'm.tenant_id', 'm.name', 'm.timezone', 'm.archived_at', 't.name as tenant_name', 'owner.email as owner_email', 'owner.is_demo_account as is_demo')
            ->orderByDesc('m.id')->paginate(PageSize::get());
    }

    public function save(Request $request, CreateMerchant $create, TenantEntitlements $entitlements, ?int $branch = null)
    {
        abort_unless($request->user()?->is_platform_admin, 403);
        $data = $request->validate(['tenant_id' => [$branch ? 'prohibited' : 'required', 'integer', 'min:1'], 'name' => ['required', 'string', 'max:120'],
            'timezone' => ['required', 'timezone:all'], 'reason' => [$branch ? 'required' : 'nullable', 'string', 'max:255']]);
        $tenant = $branch ? DB::table('merchants')->where('id', $branch)->value('tenant_id') : $data['tenant_id'];
        abort_unless($tenant, 404);

        return DB::transaction(function () use ($request, $data, $tenant, $branch, $create, $entitlements) {
            $ownerTenant = DB::table('tenants')->where('id', $tenant)->lockForUpdate()->firstOrFail();
            $before = $branch ? DB::table('merchants')->where('tenant_id', $tenant)->where('id', $branch)->lockForUpdate()->firstOrFail() : null;
            abort_if($before?->archived_at, 409, 'Pulihkan toko sebelum mengubah profilnya.');
            abort_if(DB::table('merchants')->where('tenant_id', $tenant)->when($branch, fn ($q) => $q->where('id', '!=', $branch))->whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])->exists(), 409, 'Nama toko sudah dipakai pada tenant ini.');
            if ($before) {
                $this->lifecycle->checkTimezone($before, $data['timezone']);
                DB::table('merchants')->where('id', $branch)->update(['name' => $data['name'], 'timezone' => $data['timezone'], 'updated_at' => now()]);
            } else {
                $quota = $entitlements->merchantQuota($tenant);
                abort_unless($quota['enabled'], 403, 'Langganan tenant belum aktif.');
                abort_if($quota['used'] >= $quota['limit'], 409, 'Kuota toko tenant sudah penuh; toko arsip tetap memakai kuota.');
                $branch = $create->forOwner(User::findOrFail($ownerTenant->owner_id), $tenant, $data['name'], $data['timezone']);
            }
            $after = DB::table('merchants')->find($branch);
            $this->audit->record($request, $after, $before ? 'branch_updated' : 'branch_created', $before, $after, $data['reason'] ?? null);

            return response()->json($after, $before ? 200 : 201);
        }, 3);
    }

    public function archive(Request $request, int $branch)
    {
        abort_unless($request->user()?->is_platform_admin, 403);
        $data = $request->validate(['archived' => ['required', 'boolean'], 'reason' => ['required', 'string', 'max:255']]);
        $tenant = DB::table('merchants')->where('id', $branch)->value('tenant_id');
        abort_unless($tenant, 404);

        return DB::transaction(function () use ($request, $branch, $tenant, $data) {
            DB::table('tenants')->where('id', $tenant)->lockForUpdate()->firstOrFail();
            $before = DB::table('merchants')->where('id', $branch)->lockForUpdate()->firstOrFail();
            if (($before->archived_at !== null) !== (bool) $data['archived']) {
                if ($data['archived']) {
                    $this->lifecycle->checkArchive($before);
                    DB::table('merchant_invitations')->where('merchant_id', $branch)->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
                }
                DB::table('merchants')->where('id', $branch)->update(['archived_at' => $data['archived'] ? now() : null, 'updated_at' => now()]);
                $this->audit->record($request, $before, $data['archived'] ? 'branch_archived' : 'branch_restored', $before, DB::table('merchants')->find($branch), $data['reason']);
            }

            return response()->json(DB::table('merchants')->find($branch));
        }, 3);
    }

    public function history(Request $request, int $branch)
    {
        abort_unless($request->user()?->is_platform_admin, 403);
        $request->validate(['page' => ['nullable', 'integer', 'min:1']]);
        abort_unless(DB::table('merchants')->where('id', $branch)->exists(), 404);

        return DB::table('platform_management_events')->where('merchant_id', $branch)->orderByDesc('id')->paginate(PageSize::get());
    }
}

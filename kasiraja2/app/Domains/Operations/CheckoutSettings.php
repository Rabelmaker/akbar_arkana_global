<?php

namespace App\Domains\Operations;

use App\Domains\Platform\Xendit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CheckoutSettings
{
    public function __invoke(Request $request, int $merchant)
    {
        app(CashAccess::class)->merchant($request, $merchant, 'merchant.settings.manage');
        if ($request->isMethod('put')) {
            $data = $request->validate(['tax_enabled' => ['required', 'boolean'], 'tax_rate' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'], 'receipt_width' => ['required', 'integer', 'in:58,80'], 'qris_mode' => ['required', 'in:manual,gateway']]);
            abort_if($data['qris_mode'] === 'gateway' && ! \App\Domains\Platform\IPaymu::ready() && ! app(Xendit::class)->ready(), 422, 'Gateway platform belum dikonfigurasi.');
            $tenant = DB::table('merchants')->where('id', $merchant)->value('tenant_id');
            abort_if($data['qris_mode'] === 'gateway' && ! \App\Domains\Platform\IPaymu::ready() && ! DB::table('gateway_accounts')->where('tenant_id', $tenant)->where('status', 'LIVE')->exists(), 422, 'Hubungkan dan verifikasi akun Xendit usaha terlebih dahulu.');
            DB::transaction(function () use ($request, $merchant, $data) {
                app(CashAccess::class)->lock($request, $merchant, 'merchant.settings.manage');
                DB::table('merchants')->where('id', $merchant)->update(['tax_enabled' => $data['tax_enabled'], 'tax_rate_bps' => (int) round((float) $data['tax_rate'] * 100), 'receipt_width' => $data['receipt_width'], 'qris_mode' => $data['qris_mode'], 'updated_at' => now()]);
            }, 3);
        }
        $branch = DB::table('merchants')->where('id', $merchant)->firstOrFail();

        return response()->json(['tax_enabled' => (bool) $branch->tax_enabled, 'tax_rate' => $branch->tax_rate_bps / 100, 'receipt_width' => $branch->receipt_width, 'qris_mode' => $branch->qris_mode, 'gateway_ready' => \App\Domains\Platform\IPaymu::ready() || app(Xendit::class)->ready() && DB::table('gateway_accounts')->where('tenant_id', $branch->tenant_id)->where('status', 'LIVE')->exists()]);
    }
}

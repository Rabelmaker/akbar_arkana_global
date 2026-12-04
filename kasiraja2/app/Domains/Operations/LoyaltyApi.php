<?php

namespace App\Domains\Operations;

use App\Support\PageSize;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LoyaltyApi
{
    public function __construct(private CashAccess $access, private Loyalty $loyalty) {}

    public function settings(Request $request, int $merchant)
    {
        $this->access->merchant($request, $merchant, 'merchant.settings.manage');
        if ($request->isMethod('put')) {
            $data = $request->validate(['enabled' => ['required', 'boolean'], 'mode' => ['required', 'in:fixed,amount'], 'points' => ['required', 'integer', 'between:1,1000000'], 'step' => ['required', 'numeric', CashAmounts::RULE, 'min:1'], 'minimum' => ['required', CashAmounts::RULE]]);

            return DB::transaction(function () use ($request, $merchant, $data) {
                $this->access->lock($request, $merchant, 'merchant.settings.manage');
                DB::table('loyalty_settings')->updateOrInsert(['merchant_id' => $merchant], ['enabled' => $data['enabled'], 'mode' => $data['mode'], 'points' => $data['points'], 'step_minor' => CashAmounts::minor($data['step']), 'minimum_minor' => CashAmounts::minor($data['minimum']), 'updated_at' => now()]);

                return response()->json($this->loyalty->rule($merchant));
            });
        }

        return response()->json($this->loyalty->rule($merchant));
    }

    private function action(Request $request, int $merchant, string $permission, callable $callback)
    {
        $this->access->merchant($request, $merchant, $permission);
        $request->validate(['request_id' => ['required', CashAmounts::REQUEST_KEY]]);
        $payload = $request->except('request_id');
        ksort($payload);
        $hash = hash('sha256', $request->path().json_encode($payload, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($request, $merchant, $permission, $callback, $hash) {
            $this->access->lock($request, $merchant, $permission);
            $previous = DB::table('loyalty_actions')->where('merchant_id', $merchant)->where('request_id', $request->input('request_id'))->first();
            if ($previous) {
                abort_unless(hash_equals($previous->hash, $hash), 409, 'Kunci permintaan sudah digunakan untuk data lain.');

                return response()->json(json_decode($previous->response, true, flags: JSON_THROW_ON_ERROR));
            }
            $response = $callback();
            DB::table('loyalty_actions')->insert(['merchant_id' => $merchant, 'request_id' => $request->input('request_id'), 'hash' => $hash, 'response' => json_encode($response, JSON_THROW_ON_ERROR), 'created_at' => now()]);

            return response()->json($response);
        }, 3);
    }

    public function lookup(Request $request, int $merchant)
    {
        $this->access->merchant($request, $merchant);
        $data = $request->validate(['phone' => ['required', 'string', 'max:40']]);
        $phone = CustomerPhone::normalize($data['phone']);
        $rows = DB::table('customers')->where('merchant_id', $merchant)->where('phone_normalized', $phone)->whereNull('deleted_at')->whereNull('archived_at')->limit(2)->get();
        abort_if($rows->count() > 1, 409, 'Nomor HP digunakan beberapa pelanggan. Pemilik toko perlu memperbaiki data.');
        if (! $rows->count()) {
            $old = DB::table('loyalty_accounts')->where('merchant_id', $merchant)->where('phone', $phone)->exists() || DB::table('customers')->where('merchant_id', $merchant)->where('phone_normalized', $phone)->exists();
            abort_if($old, 409, 'Nomor pelanggan pernah terdaftar. Pemilik toko perlu memulihkan data.');

            return response()->json(['found' => false, 'phone' => $phone]);
        }

        return response()->json(['found' => true, ...$this->loyalty->view($merchant, $rows[0]->id)]);
    }

    public function register(Request $request, int $merchant)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'phone' => ['required', 'string', 'max:40']]);

        return $this->action($request, $merchant, 'pos.use', function () use ($merchant, $data) {
            $phone = CustomerPhone::normalize($data['phone']);
            $matches = DB::table('customers')->where('merchant_id', $merchant)->where('phone_normalized', $phone)->get();
            abort_if($matches->count() > 1, 409, 'Nomor HP duplikat. Hubungi pemilik toko.');
            $customer = $matches->first();
            if ($customer) {
                abort_if($customer->deleted_at || $customer->archived_at, 409, 'Pelanggan harus dipulihkan oleh pemilik toko.');
                $id = $customer->id;
            } else {
                abort_if(DB::table('loyalty_accounts')->where('merchant_id', $merchant)->where('phone', $phone)->exists(), 409, 'Nomor ini memiliki akun poin. Hubungi pemilik toko.');
                $id = DB::table('customers')->insertGetId(['merchant_id' => $merchant, 'name' => $data['name'], 'phone' => $phone, 'phone_normalized' => $phone, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->loyalty->account($merchant, $id);

            return $this->loyalty->view($merchant, $id);
        });
    }

    public function show(Request $request, int $merchant, int $customer)
    {
        $this->access->merchant($request, $merchant);

        return response()->json($this->loyalty->view($merchant, $customer));
    }

    public function rewards(Request $request, int $merchant)
    {
        $this->access->merchant($request, $merchant);

        return response()->json(['rewards' => $this->loyalty->rewards($merchant)]);
    }

    public function entries(Request $request, int $merchant, int $customer)
    {
        $this->access->merchant($request, $merchant);
        $this->loyalty->customer($merchant, $customer);
        $account = DB::table('loyalty_accounts')->where('merchant_id', $merchant)->where('customer_id', $customer)->value('id');

        return response()->json(DB::table('loyalty_entries')->where('account_id', $account ?? 0)->orderByDesc('id')->paginate(PageSize::get()));
    }

    public function redeem(Request $request, int $merchant, int $customer)
    {
        $data = $request->validate(['promotion_id' => ['required', 'integer', 'min:1']]);

        return $this->action($request, $merchant, 'pos.use', fn () => $this->loyalty->redeem($merchant, $customer, $data['promotion_id'], $request->user()->id));
    }

    public function adjust(Request $request, int $merchant, int $customer)
    {
        $data = $request->validate(['delta' => ['required', 'integer', 'between:-1000000000,1000000000', 'not_in:0'], 'reason' => ['required', 'string', 'max:500']]);

        return $this->action($request, $merchant, 'merchant.settings.manage', function () use ($request, $merchant, $customer, $data) {
            $account = $this->loyalty->account($merchant, $customer);
            $this->loyalty->entry($account, $data['delta'], 'adjust', 'adjust:'.$merchant.':'.$request->input('request_id'), $data['reason'], $request->user()->id);

            return $this->loyalty->view($merchant, $customer);
        });
    }

    public function revoke(Request $request, int $merchant, int $voucher)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return $this->action($request, $merchant, 'merchant.settings.manage', fn () => $this->loyalty->revoke($merchant, $voucher, $request->user()->id, $data['reason']));
    }

    public function restore(Request $request, int $merchant, int $customer)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return $this->action($request, $merchant, 'merchant.settings.manage', function () use ($request, $merchant, $customer, $data) {
            $record = DB::table('customers')->where('merchant_id', $merchant)->where('id', $customer)->firstOrFail();
            abort_unless($record->deleted_at || $record->archived_at, 409, 'Pelanggan sudah aktif.');
            $hasAccount = DB::table('loyalty_accounts')->where('merchant_id', $merchant)->where('customer_id', $customer)->exists();
            $phone = CustomerPhone::normalize($record->phone, $hasAccount);
            abort_if($phone && DB::table('customers')->where('merchant_id', $merchant)->where('phone_normalized', $phone)->where('id', '!=', $customer)->whereNull('deleted_at')->exists(), 409, 'Nomor masih digunakan pelanggan lain.');
            DB::table('customers')->where('id', $customer)->update(['deleted_at' => null, 'archived_at' => null, 'updated_at' => now()]);
            if ($phone) {
                $account = $this->loyalty->account($merchant, $customer);
                $this->loyalty->entry($account, 0, 'restore', 'restore:'.$merchant.':'.$request->input('request_id'), $data['reason'], $request->user()->id);
            }

            return $this->loyalty->view($merchant, $customer);
        });
    }

    public function attach(Request $request, int $merchant, int $order)
    {
        $data = $request->validate(['customer_id' => ['required', 'integer', 'min:1']]);

        return $this->action($request, $merchant, 'pos.use', function () use ($merchant, $order, $data) {
            $record = DB::table('sales_orders')->where('merchant_id', $merchant)->where('id', $order)->lockForUpdate()->firstOrFail();
            abort_unless($record->payment_status === 'pending' && $record->status !== 'cancelled' && ! $record->reward_voucher_id, 409, 'Pelanggan tidak dapat diganti setelah lunas atau saat voucher hadiah dicadangkan.');
            $customer = $this->loyalty->customer($merchant, $data['customer_id']);
            $this->loyalty->account($merchant, $customer->id);
            DB::table('sales_orders')->where('id', $order)->update(['customer_id' => $customer->id, 'customer_name' => $customer->name, 'customer_phone' => $customer->phone, 'updated_at' => now()]);

            return ['attached' => true];
        });
    }
}

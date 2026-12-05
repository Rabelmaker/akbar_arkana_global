<?php

namespace App\Domains\Operations;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class CustomerAccess
{
    public function current(Request $request, int $merchant): ?object
    {
        if (! $request->hasSession()) {
            return null;
        }
        $identity = $request->session()->get('customer_accounts.'.$merchant);
        if (! $identity) {
            return null;
        }

        return DB::table('customers')->where('merchant_id', $merchant)->where('id', $identity['id'])->where('pin_version', $identity['version'])->whereNotNull('pin_hash')->whereNull('deleted_at')->whereNull('archived_at')->first();
    }

    public function requireCustomer(Request $request, int $merchant): object
    {
        $customer = $this->current($request, $merchant);
        abort_unless($customer, 401, 'Masuk dengan nomor HP dan PIN terlebih dahulu.');

        return $customer;
    }

    private function signedIn(Request $request, object $customer): array
    {
        $request->session()->regenerate();
        $request->session()->put('customer_accounts.'.$customer->merchant_id, ['id' => $customer->id, 'version' => $customer->pin_version]);

        return ['customer' => ['id' => $customer->id, 'name' => $customer->name, 'phone' => $customer->phone], 'csrf_token' => $request->session()->token()];
    }

    public function session(Request $request, string $token)
    {
        $link = app(PublicMenus::class)->resolve($token);
        $customer = $this->current($request, $link->merchant_id);

        return response()->json(['customer' => $customer ? ['id' => $customer->id, 'name' => $customer->name, 'phone' => $customer->phone] : null])->header('Cache-Control', 'no-store');
    }

    public function register(Request $request, string $token)
    {
        $link = app(PublicMenus::class)->resolve($token);
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'phone' => ['required', 'string', 'max:40'], 'pin' => ['required', 'string', 'regex:/^[0-9]{6}$/D', 'confirmed']]);
        $phone = CustomerPhone::normalize($data['phone']);

        return DB::transaction(function () use ($request, $link, $data, $phone) {
            DB::table('merchants')->where('id', $link->merchant_id)->lockForUpdate()->firstOrFail();
            abort_if(DB::table('customers')->where('merchant_id', $link->merchant_id)->where('phone_normalized', $phone)->exists() || DB::table('loyalty_accounts')->where('merchant_id', $link->merchant_id)->where('phone', $phone)->exists(), 409, 'Nomor sudah terdaftar. Silakan masuk atau minta aktivasi PIN kepada kasir.');
            $id = DB::table('customers')->insertGetId(['merchant_id' => $link->merchant_id, 'name' => $data['name'], 'phone' => $phone, 'phone_normalized' => $phone, 'pin_hash' => Hash::make($data['pin']), 'pin_version' => 1, 'created_at' => now(), 'updated_at' => now()]);
            app(Loyalty::class)->account($link->merchant_id, $id);

            return response()->json($this->signedIn($request, DB::table('customers')->where('id', $id)->firstOrFail()), 201);
        }, 3);
    }

    public function login(Request $request, string $token)
    {
        $link = app(PublicMenus::class)->resolve($token);
        $data = $request->validate(['phone' => ['required', 'string', 'max:40'], 'pin' => ['required', 'string', 'regex:/^[0-9]{6}$/D']]);
        $phone = CustomerPhone::normalize($data['phone']);
        $key = 'customer-pin:'.$link->merchant_id.':'.hash('sha256', $phone.'|'.$request->ip());
        abort_if(RateLimiter::tooManyAttempts($key, 5), 429, 'Terlalu banyak percobaan. Coba kembali dalam 15 menit.');
        $rows = DB::table('customers')->where('merchant_id', $link->merchant_id)->where('phone_normalized', $phone)->whereNull('deleted_at')->whereNull('archived_at')->limit(2)->get();
        $customer = $rows->count() === 1 ? $rows->first() : null;
        if (! $customer || ! $customer->pin_hash || ! Hash::check($data['pin'], $customer->pin_hash)) {
            RateLimiter::hit($key, 900);
            abort(422, 'Nomor HP atau PIN tidak sesuai. Pelanggan lama dapat meminta aktivasi kepada kasir.');
        }
        RateLimiter::clear($key);

        return response()->json($this->signedIn($request, $customer));
    }

    public function changePin(Request $request, string $token)
    {
        $link = app(PublicMenus::class)->resolve($token);
        $customer = $this->requireCustomer($request, $link->merchant_id);
        $d = $request->validate(['old_pin' => 'required|string|regex:/^[0-9]{6}$/D', 'pin' => 'required|string|regex:/^[0-9]{6}$/D|confirmed']);
        $key = 'change-pin:'.$customer->id.':'.$request->ip();
        abort_if(RateLimiter::tooManyAttempts($key, 5), 429, 'Coba kembali dalam 15 menit.');
        if (! Hash::check($d['old_pin'], $customer->pin_hash)) {
            RateLimiter::hit($key, 900);
            abort(422, 'PIN lama tidak sesuai.');
        }
        DB::transaction(function () use ($customer, $d) {
            $row = DB::table('customers')->where('id', $customer->id)->lockForUpdate()->firstOrFail();
            abort_unless($row->pin_version === $customer->pin_version, 409, 'Sesi akun berubah. Masuk kembali.');
            DB::table('customers')->where('id', $row->id)->update(['pin_hash' => Hash::make($d['pin']), 'pin_version' => $row->pin_version + 1, 'updated_at' => now()]);
        });
        RateLimiter::clear($key);

        return response()->json($this->signedIn($request, DB::table('customers')->find($customer->id)));
    }

    public function logout(Request $request, string $token)
    {
        $link = app(PublicMenus::class)->resolve($token);
        $request->session()->forget('customer_accounts.'.$link->merchant_id);
        $request->session()->regenerate();

        return response()->json(['customer' => null, 'csrf_token' => $request->session()->token()]);
    }

    public function wallet(Request $request, string $token)
    {
        $link = app(PublicMenus::class)->resolve($token);
        $customer = $this->requireCustomer($request, $link->merchant_id);

        return response()->json([...app(Loyalty::class)->view($link->merchant_id, $customer->id), 'rewards' => app(Loyalty::class)->rewards($link->merchant_id)])->header('Cache-Control', 'no-store');
    }

    public function redeem(Request $request, string $token)
    {
        $link = app(PublicMenus::class)->resolve($token);
        $customer = $this->requireCustomer($request, $link->merchant_id);
        $data = $request->validate(['request_id' => ['required', CashAmounts::REQUEST_KEY], 'promotion_id' => ['required', 'integer', 'min:1']]);

        return DB::transaction(function () use ($link, $customer, $data) {
            DB::table('merchants')->where('id', $link->merchant_id)->lockForUpdate()->firstOrFail();
            $key = 'public-redeem:'.$customer->id.':'.$data['request_id'];
            $hash = hash('sha256', $key.':'.$data['promotion_id']);
            $action = DB::table('loyalty_actions')->where('merchant_id', $link->merchant_id)->where('request_id', $data['request_id'])->first();
            if ($action) {
                abort_unless(hash_equals($action->hash, $hash), 409, 'Kunci penukaran sudah digunakan.');

                return response()->json(json_decode($action->response, true));
            }
            $reward = app(Loyalty::class)->redeem($link->merchant_id, $customer->id, $data['promotion_id'], null);
            DB::table('loyalty_actions')->insert(['merchant_id' => $link->merchant_id, 'request_id' => $data['request_id'], 'hash' => $hash, 'response' => json_encode($reward), 'created_at' => now()]);

            return response()->json($reward);
        }, 3);
    }

    public function activation(Request $request, int $merchant, int $customer)
    {
        app(CashAccess::class)->merchant($request, $merchant);

        return DB::transaction(function () use ($request, $merchant, $customer) {
            app(CashAccess::class)->lock($request, $merchant);
            $record = app(Loyalty::class)->customer($merchant, $customer);
            CustomerPhone::normalize($record->phone);
            DB::table('customer_pin_tokens')->where('customer_id', $customer)->whereNull('used_at')->update(['used_at' => now()]);
            $token = bin2hex(random_bytes(32));
            DB::table('customer_pin_tokens')->insert(['customer_id' => $customer, 'user_id' => $request->user()->id, 'hash' => hash('sha256', $token), 'expires_at' => now()->addMinutes(15), 'created_at' => now(), 'updated_at' => now()]);

            return response()->json(['url' => url('/customer-access/'.$token), 'expires_in' => 900]);
        }, 3);
    }

    public function activate(Request $request, string $token)
    {
        $data = $request->validate(['pin' => ['required', 'string', 'regex:/^[0-9]{6}$/D', 'confirmed']]);

        return DB::transaction(function () use ($request, $token, $data) {
            $row = DB::table('customer_pin_tokens')->where('hash', hash('sha256', $token))->lockForUpdate()->firstOrFail();
            abort_if($row->used_at || now()->gte($row->expires_at), 410, 'Tautan aktivasi sudah digunakan atau kedaluwarsa.');
            $customer = DB::table('customers')->where('id', $row->customer_id)->whereNull('deleted_at')->whereNull('archived_at')->lockForUpdate()->firstOrFail();
            DB::table('customers')->where('id', $customer->id)->update(['pin_hash' => Hash::make($data['pin']), 'pin_version' => $customer->pin_version + 1, 'updated_at' => now()]);
            DB::table('customer_pin_tokens')->where('id', $row->id)->update(['used_at' => now()]);

            return response()->json($this->signedIn($request, DB::table('customers')->where('id', $customer->id)->firstOrFail()));
        }, 3);
    }
}
